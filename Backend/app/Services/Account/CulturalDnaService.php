<?php

namespace App\Services\Account;

use App\Catalog\Providers\IgdbGameProvider;
use App\Catalog\Providers\TmdbMovieProvider;
use App\Catalog\Providers\TmdbTvProvider;
use App\Catalog\Providers\WikidataPlaceProvider;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemCredit;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * ADN cultural: resume los gustos de una persona a partir de sus notas. Los umbrales salen de config('dna').
 *
 * Se cachea por usuario, sin los modelos: ItemListResource lleva el voto de quien mira, y un título puede dejar de
 * ser visible durante la caché. La borra cada escritura de un voto (Vote::booted()).
 *
 * El resultado lleva también lo que solo puede ver su dueño: lo separan los recursos. Fuera de su propia página se usa
 * siempre CulturalDnaResource.
 */
class CulturalDnaService
{
    public const STRICTER = 'stricter';

    public const MORE_GENEROUS = 'more_generous';

    public const SIMILAR = 'similar';

    public const MAINSTREAM = 'mainstream';

    public const BALANCED = 'balanced';

    public const NICHE = 'niche';

    /** Favoritos del ADN de cada categoría. Una que no esté aquí no tiene ADN propio. */
    private const CATEGORY_FAVORITES = [
        TmdbMovieProvider::CATEGORY_SLUG => ['genres', 'directors', 'cast'],
        TmdbTvProvider::CATEGORY_SLUG => ['genres', 'creators', 'cast'],
        IgdbGameProvider::CATEGORY_SLUG => ['genres', 'platforms', 'studios'],
        WikidataPlaceProvider::CATEGORY_SLUG => ['countries', 'regions'],
    ];

    /** Los favoritos que salen de un atributo de la ficha. */
    private const ATTRIBUTES = [
        'genres' => 'genres',
        'platforms' => 'platforms',
        'studios' => 'developers',
        'countries' => 'country',
        'regions' => 'region',
    ];

    /** Los favoritos que salen de las personas del título. */
    private const CREDIT_ROLES = [
        'directors' => ItemCredit::ROLE_DIRECTOR,
        'creators' => ItemCredit::ROLE_CREATOR,
        'cast' => ItemCredit::ROLE_CAST,
    ];

    public static function forgetCache(string $userId): void
    {
        Cache::forget(self::cacheKey($userId));
    }

    /**
     * ADN del usuario. Un apartado sin datos suficientes va vacío o a null; por debajo de dna.min_titles, todos
     * menos `by_category`, que tiene su propio mínimo (dna.category_min_titles).
     *
     * @param  User  $user  De quién es el ADN.
     * @param  User|null  $viewer  Usuario con sesión, para cargar su voto en el título a contracorriente (`userVote`).
     * @return array{
     *     rated: int,
     *     missing: int,
     *     categories: Collection<int, array{category: Category, titles: int, percentage: int}>,
     *     genres: array<int, array{name: string, titles: int, average: float}>,
     *     decade: array{year: int, titles: int, average: float}|null,
     *     community: array{average: float, community_average: float, titles: int, verdict: string}|null,
     *     contrarian: array{item: Item, rating: int}|null,
     *     archetype: array{key: string, name: string, phrase: string}|null,
     *     least_liked_genres: array<int, array{name: string, titles: int, average: float}>,
     *     popularity: array{niche_percentage: int, titles: int, verdict: string}|null,
     *     hidden_gem: array{item: Item, rating: int}|null,
     *     by_category: Collection<int, array{category: Category, rated: int, missing: int, decade: array{year: int, titles: int, average: float}|null, favorites: array<string, array<int, array{name: string, titles: int, average: float}>>}>
     * }
     */
    public function forUser(User $user, ?User $viewer): array
    {
        $dna = Cache::remember(
            self::cacheKey($user->id),
            now()->addMinutes(config('dna.cache_minutes')),
            fn () => $this->calculate($user),
        );

        $categories = Category::query()->listed()->get();
        $items = Item::query()
            ->visible()
            ->whereKey(array_column(array_filter([$dna['contrarian'], $dna['hidden_gem']]), 'item_id'))
            ->with('category')
            ->withUserVote($viewer)
            ->get()
            ->keyBy('id');

        return [
            ...$dna,
            'categories' => $this->hydrateCategories($dna['categories'], $categories->keyBy('id')),
            'contrarian' => $this->hydrateItem($dna['contrarian'], $items),
            'hidden_gem' => $this->hydrateItem($dna['hidden_gem'], $items),
            'by_category' => $categories
                ->whereIn('slug', array_keys($dna['by_category']))
                ->map(fn (Category $category) => ['category' => $category, ...$dna['by_category'][$category->slug]])
                ->values(),
        ];
    }

    private static function cacheKey(string $userId): string
    {
        // La versión cambia con la forma de lo guardado: un despliegue no vacía la caché.
        return "dna:v2:{$userId}";
    }

    private function calculate(User $user): array
    {
        $items = $this->ratedItems($user);
        $byCategory = $this->byCategory($items, $this->creditRatings($user));
        $missing = max(0, config('dna.min_titles') - $items->count());

        if ($missing > 0) {
            return [
                'rated' => $items->count(),
                'missing' => $missing,
                'categories' => [],
                'genres' => [],
                'decade' => null,
                'community' => null,
                'contrarian' => null,
                'archetype' => null,
                'least_liked_genres' => [],
                'popularity' => null,
                'hidden_gem' => null,
                'by_category' => $byCategory,
            ];
        }

        $withCommunity = $items->where('vote_count', '>=', config('dna.community_min_votes'));
        $community = $this->community($withCommunity);
        $genres = $this->ratingsByAttribute($items, 'genres');
        $limits = $this->nicheLimits();
        $withPopularity = $items->filter(fn (Item $item) => $item->popularity > 0 && $limits->has($item->category_id));
        $niche = $withPopularity->filter(fn (Item $item) => $item->popularity < $limits[$item->category_id]);
        $popularity = $this->popularity($withPopularity->count(), $niche->count());

        return [
            'rated' => $items->count(),
            'missing' => 0,
            'categories' => $this->categories($items),
            'genres' => $this->named($this->favorites($genres)),
            'decade' => $this->favoriteDecade($items),
            'community' => $community,
            'contrarian' => $this->contrarian($withCommunity),
            'archetype' => $this->archetype($this->traits($items, $withCommunity, $community, $popularity)),
            'least_liked_genres' => $this->named($this->leastLiked($genres)),
            'popularity' => $popularity,
            'hidden_gem' => $this->hiddenGem($niche, $limits),
            'by_category' => $byCategory,
        ];
    }

    /** Títulos visibles que ha valorado el usuario. */
    private function ratedItemsQuery(User $user): Builder
    {
        return Item::query()
            ->ratedBy($user)
            ->join('categories', 'categories.id', '=', 'items.category_id');
    }

    /**
     * Cada título lleva su nota (0–100) en `user_rating` y el slug de su categoría en `category_slug`.
     *
     * @return Collection<int, Item>
     */
    private function ratedItems(User $user): Collection
    {
        return $this->ratedItemsQuery($user)
            ->orderBy('items.id')
            ->select([
                'items.id', 'items.category_id', 'items.released_at', 'items.attributes', 'items.vote_avg', 'items.vote_count',
                'items.popularity', 'votes.rating as user_rating', 'categories.slug as category_slug',
            ])
            ->get();
    }

    /**
     * Notas de los títulos de cada persona, por categoría y papel. Se agrupan en la base de datos, que descarta a quienes
     * no llegan al mínimo: casi todo el reparto. Solo cuentan los papeles que salen en la ficha del título.
     *
     * @return Collection<int, object{category_slug: string, role: string, person_id: int, name: string, ratings: string}>
     */
    private function creditRatings(User $user): Collection
    {
        return $this->ratedItemsQuery($user)
            ->join('item_credits', 'item_credits.item_id', '=', 'items.id')
            ->join('people', 'people.id', '=', 'item_credits.person_id')
            ->whereNotNull('item_credits.position')
            ->groupBy('categories.slug', 'item_credits.role', 'people.id')
            ->havingRaw('count(*) >= ?', [config('dna.favorites.min_titles')])
            ->select(['categories.slug as category_slug', 'item_credits.role', 'people.id as person_id', 'people.name'])
            ->selectRaw('json_agg(votes.rating) as ratings')
            ->toBase()
            ->get();
    }

    /**
     * @param  Collection<int, Item>  $items
     * @return array<string, array{rated: int, missing: int, decade: array|null, favorites: array<string, array>}>
     */
    private function byCategory(Collection $items, Collection $credits): array
    {
        return collect(self::CATEGORY_FAVORITES)
            ->map(function (array $kinds, string $slug) use ($items, $credits) {
                $items = $items->where('category_slug', $slug);
                $missing = max(0, config('dna.category_min_titles') - $items->count());

                return [
                    'rated' => $items->count(),
                    'missing' => $missing,
                    'decade' => $missing > 0 ? null : $this->favoriteDecade($items),
                    'favorites' => collect($kinds)->mapWithKeys(fn (string $kind) => [$kind => match (true) {
                        $missing > 0 => [],
                        isset(self::ATTRIBUTES[$kind]) => $this->named($this->favorites($this->ratingsByAttribute($items, self::ATTRIBUTES[$kind]))),
                        default => $this->favoritePeople($credits->where('category_slug', $slug)->where('role', self::CREDIT_ROLES[$kind])),
                    }])->all(),
                ];
            })
            ->all();
    }

    /** @return array<int, array{name: string, titles: int, average: float}> */
    private function favoritePeople(Collection $credits): array
    {
        $ratings = $credits->pluck('ratings', 'person_id')->map(fn (string $ratings) => json_decode($ratings))->all();

        return $this->named($this->favorites($ratings), $credits->pluck('name', 'person_id')->all());
    }

    /**
     * @param  Collection<int, Item>  $items
     * @return array<int, array{id: string, titles: int, percentage: int}>
     */
    private function categories(Collection $items): array
    {
        return $items->countBy('category_id')
            ->sortDesc()
            ->map(fn (int $titles, string $id) => [
                'id' => $id,
                'titles' => $titles,
                'percentage' => $this->percentage($titles, $items->count()),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Item>  $items
     * @return array<int|string, array<int, int>> Notas de cada valor del atributo, que puede ser un texto o una lista.
     */
    private function ratingsByAttribute(Collection $items, string $attribute): array
    {
        $ratings = [];

        foreach ($items as $item) {
            foreach (array_unique((array) ($item->getAttribute('attributes')[$attribute] ?? [])) as $value) {
                $ratings[$value][] = $item->user_rating;
            }
        }

        return $ratings;
    }

    /**
     * @param  Collection<int, Item>  $items
     * @return array{year: int, titles: int, average: float}|null
     */
    private function favoriteDecade(Collection $items): ?array
    {
        $ratings = [];

        foreach ($items as $item) {
            $year = $item->releaseYear();

            if ($year !== null) {
                $ratings[intdiv($year, 10) * 10][] = $item->user_rating;
            }
        }

        $decade = $this->favorites($ratings)->first();

        return $decade === null ? null : ['year' => $decade['key'], 'titles' => $decade['titles'], 'average' => $decade['average']];
    }

    /**
     * Grupos que gustan, del más al menos. Un grupo que no pasa del centro no es un favorito.
     *
     * @param  array<int|string, array<int, int>>  $ratings  Notas de cada grupo.
     * @return Collection<int, array{key: int|string, titles: int, average: float, reduced: float}>
     */
    private function favorites(array $ratings): Collection
    {
        return $this->reduced($ratings)
            ->where('reduced', '>', config('affinity.center'))
            ->sortBy([['reduced', 'desc'], ['titles', 'desc'], ['key', 'asc']])
            ->values();
    }

    /**
     * Grupos que no llegan al centro, empezando por el que menos gusta.
     *
     * @param  array<int|string, array<int, int>>  $ratings  Notas de cada grupo.
     * @return Collection<int, array{key: int|string, titles: int, average: float, reduced: float}>
     */
    private function leastLiked(array $ratings): Collection
    {
        return $this->reduced($ratings)
            ->where('reduced', '<', config('affinity.center'))
            ->sortBy([['reduced', 'asc'], ['titles', 'desc'], ['key', 'asc']])
            ->values();
    }

    /**
     * La nota media de cada grupo con títulos suficientes, reducida hacia el centro según cuántos tiene, para que dos
     * dieces no ganen a veinte nueves.
     *
     * @param  array<int|string, array<int, int>>  $ratings  Notas de cada grupo.
     * @return Collection<int|string, array{key: int|string, titles: int, average: float, reduced: float}>
     */
    private function reduced(array $ratings): Collection
    {
        $center = config('affinity.center');
        $minTitles = config('dna.favorites.min_titles');
        $shrinkage = config('dna.favorites.shrinkage');

        return collect($ratings)
            ->filter(fn (array $group) => count($group) >= $minTitles)
            ->map(function (array $group, int|string $key) use ($center, $shrinkage) {
                $titles = count($group);
                $average = array_sum($group) / $titles;

                return [
                    'key' => $key,
                    'titles' => $titles,
                    'average' => round($average, 1),
                    'reduced' => $center + ($average - $center) * $titles / ($titles + $shrinkage),
                ];
            });
    }

    /**
     * Los primeros grupos, como los enseña la API.
     *
     * @param  Collection<int, array{key: int|string, titles: int, average: float, reduced: float}>  $groups
     * @param  array<int, string>  $names  Nombre de cada grupo, si no es su clave.
     * @return array<int, array{name: string, titles: int, average: float}>
     */
    private function named(Collection $groups, array $names = []): array
    {
        return $groups
            ->take(config('dna.favorites.limit'))
            ->map(fn (array $group) => [
                'name' => $names[$group['key']] ?? (string) $group['key'],
                'titles' => $group['titles'],
                'average' => $group['average'],
            ])
            ->all();
    }

    /**
     * Las dos medias salen de los mismos títulos: así se comparan las notas y no qué ha visto cada uno.
     *
     * @param  Collection<int, Item>  $items  Títulos con votos suficientes de la comunidad.
     * @return array{average: float, community_average: float, titles: int, verdict: string}|null
     */
    private function community(Collection $items): ?array
    {
        if ($items->count() < config('dna.comparison.min_titles')) {
            return null;
        }

        $average = round($items->avg('user_rating'), 1);
        $communityAverage = round($items->avg('rating_avg'), 1);
        $difference = $average - $communityAverage;

        return [
            'average' => $average,
            'community_average' => $communityAverage,
            'titles' => $items->count(),
            'verdict' => match (true) {
                abs($difference) <= config('dna.comparison.similar_margin') => self::SIMILAR,
                $difference < 0 => self::STRICTER,
                default => self::MORE_GENEROUS,
            },
        ];
    }

    /**
     * @param  Collection<int, Item>  $items  Títulos con votos suficientes de la comunidad.
     * @return array{item_id: string, rating: int}|null
     */
    private function contrarian(Collection $items): ?array
    {
        $item = $items
            ->filter(fn (Item $item) => $item->user_rating != $item->rating_avg)
            ->sortByDesc(fn (Item $item) => abs($item->user_rating - $item->rating_avg))
            ->first();

        return $item === null ? null : ['item_id' => $item->id, 'rating' => $item->user_rating];
    }

    /**
     * Popularidad por debajo de la cual un título es minoritario, por categoría: cada fuente la mide en una escala
     * distinta. Un 0 es que no hay dato. Los destinos no tienen límite porque su popularidad es la población, que no dice
     * si un sitio es conocido: Venecia saldría como una rareza. Recorre el catálogo entero y es igual para todos: va en caché.
     *
     * @return Collection<string, float>
     */
    private function nicheLimits(): Collection
    {
        return collect(Cache::remember('dna:niche_limits', now()->addMinutes(config('dna.cache_minutes')), fn () => Item::query()
            ->active()
            ->whereHas('category', fn ($category) => $category->active()->where('slug', '!=', WikidataPlaceProvider::CATEGORY_SLUG))
            ->where('popularity', '>', 0)
            ->groupBy('category_id')
            ->select('category_id')
            ->selectRaw('percentile_cont(?) WITHIN GROUP (ORDER BY popularity) AS niche_limit', [config('dna.popularity.niche_quantile')])
            ->toBase()
            ->pluck('niche_limit', 'category_id')
            ->all()));
    }

    /** @return array{niche_percentage: int, titles: int, verdict: string}|null */
    private function popularity(int $titles, int $nicheTitles): ?array
    {
        if ($titles < config('dna.popularity.min_titles')) {
            return null;
        }

        $percentage = $this->percentage($nicheTitles, $titles);

        return [
            'niche_percentage' => $percentage,
            'titles' => $titles,
            'verdict' => match (true) {
                $percentage >= config('dna.popularity.niche_from') => self::NICHE,
                $percentage <= config('dna.popularity.mainstream_to') => self::MAINSTREAM,
                default => self::BALANCED,
            },
        ];
    }

    /**
     * El título minoritario con la nota más alta; a igual nota, el menos popular para su categoría.
     *
     * @param  Collection<int, Item>  $niche
     * @param  Collection<string, float>  $limits
     * @return array{item_id: string, rating: int}|null
     */
    private function hiddenGem(Collection $niche, Collection $limits): ?array
    {
        $item = $niche
            ->where('user_rating', '>=', config('dna.hidden_gem_min_rating'))
            ->sortBy([
                ['user_rating', 'desc'],
                fn (Item $a, Item $b) => $a->popularity / $limits[$a->category_id] <=> $b->popularity / $limits[$b->category_id],
            ])
            ->first();

        return $item === null ? null : ['item_id' => $item->id, 'rating' => $item->user_rating];
    }

    /**
     * Lo que miran los arquetipos (dna.archetypes). Un rasgo sin datos suficientes es null.
     *
     * @param  Collection<int, Item>  $items
     * @param  Collection<int, Item>  $withCommunity
     * @return array<string, float|int|null>
     */
    private function traits(Collection $items, Collection $withCommunity, ?array $community, ?array $popularity): array
    {
        $shares = $items->countBy('category_slug')->map(fn (int $titles) => $this->percentage($titles, $items->count()));
        $years = $items->map(fn (Item $item) => $item->releaseYear())->filter();
        $classicUntil = now()->year - config('dna.classic_years');
        $recentFrom = now()->year - config('dna.recent_years');
        $difference = $community === null ? null : round($community['average'] - $community['community_average'], 1);

        return [
            'niche' => $popularity['niche_percentage'] ?? null,
            'mainstream' => $popularity === null ? null : 100 - $popularity['niche_percentage'],
            'stricter' => $difference === null ? null : -$difference,
            'more_generous' => $difference,
            'independent' => $community === null ? null : $withCommunity->avg(fn (Item $item) => abs($item->user_rating - $item->rating_avg)),
            'classic' => $this->percentage($years->filter(fn (int $year) => $year <= $classicUntil)->count(), $items->count()),
            'recent' => $this->percentage($years->filter(fn (int $year) => $year >= $recentFrom)->count(), $items->count()),
            'variety' => $shares->filter(fn (int $share) => $share >= config('dna.variety_min_percentage'))->count(),
            ...$shares->all(),
        ];
    }

    /**
     * El primero de la lista que cumple todas sus condiciones. El último no tiene ninguna, así que siempre toca uno.
     *
     * @param  array<string, float|int|null>  $traits
     * @return array{key: string, name: string, phrase: string}
     */
    private function archetype(array $traits): array
    {
        $archetype = collect(config('dna.archetypes'))->first(
            fn (array $archetype) => collect($archetype['when'])->every(fn (int $minimum, string $trait) => ($traits[$trait] ?? 0) >= $minimum),
        );

        return Arr::except($archetype, 'when');
    }

    private function percentage(int $part, int $total): int
    {
        return (int) round($part * 100 / $total);
    }

    /**
     * @param  array<int, array{id: string, titles: int, percentage: int}>  $entries
     * @param  Collection<string, Category>  $categories
     * @return Collection<int, array{category: Category, titles: int, percentage: int}>
     */
    private function hydrateCategories(array $entries, Collection $categories): Collection
    {
        return collect($entries)
            ->filter(fn (array $entry) => $categories->has($entry['id']))
            ->map(fn (array $entry) => [
                'category' => $categories[$entry['id']],
                'titles' => $entry['titles'],
                'percentage' => $entry['percentage'],
            ])
            ->values();
    }

    /**
     * @param  array{item_id: string, rating: int}|null  $entry
     * @param  Collection<string, Item>  $items
     * @return array{item: Item, rating: int}|null
     */
    private function hydrateItem(?array $entry, Collection $items): ?array
    {
        $item = $entry === null ? null : $items->get($entry['item_id']);

        return $item === null ? null : ['item' => $item, 'rating' => $entry['rating']];
    }
}
