<?php

namespace App\Services\Account;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * ADN cultural: resume los gustos de una persona a partir de sus notas. Los umbrales salen de config('dna').
 *
 * Se cachea por usuario, sin los modelos: ItemListResource lleva el voto de quien mira, y un título puede dejar de
 * ser visible durante la caché. La borra cada escritura de un voto (Vote::booted()).
 */
class CulturalDnaService
{
    public const STRICTER = 'stricter';

    public const MORE_GENEROUS = 'more_generous';

    public const SIMILAR = 'similar';

    public static function forgetCache(string $userId): void
    {
        Cache::forget(self::cacheKey($userId));
    }

    /**
     * ADN del usuario. Un apartado sin datos suficientes va vacío o a null; por debajo de dna.min_titles, todos.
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
     *     contrarian: array{item: Item, rating: int}|null
     * }
     */
    public function forUser(User $user, ?User $viewer): array
    {
        $dna = Cache::remember(
            self::cacheKey($user->id),
            now()->addMinutes((int) config('dna.cache_minutes', 60)),
            fn () => $this->calculate($user),
        );

        return [
            ...$dna,
            'categories' => $this->hydrateCategories($dna['categories']),
            'contrarian' => $this->hydrateContrarian($dna['contrarian'], $viewer),
        ];
    }

    private static function cacheKey(string $userId): string
    {
        return "dna:{$userId}";
    }

    private function calculate(User $user): array
    {
        $items = $this->ratedItems($user);
        $missing = max(0, (int) config('dna.min_titles', 10) - $items->count());
        $enough = $missing === 0;
        $withCommunity = $items->where('vote_count', '>=', (int) config('dna.community_min_votes', 5));

        return [
            'rated' => $items->count(),
            'missing' => $missing,
            'categories' => $enough ? $this->categories($items) : [],
            'genres' => $enough ? $this->favoriteGenres($items) : [],
            'decade' => $enough ? $this->favoriteDecade($items) : null,
            'community' => $enough ? $this->community($withCommunity) : null,
            'contrarian' => $enough ? $this->contrarian($withCommunity) : null,
        ];
    }

    /**
     * Títulos visibles que ha valorado el usuario, cada uno con su nota (0–100) en `user_rating`.
     *
     * @return Collection<int, Item>
     */
    private function ratedItems(User $user): Collection
    {
        return Item::query()
            ->visible()
            ->join('votes', 'votes.item_id', '=', 'items.id')
            ->where('votes.user_id', $user->id)
            ->whereIn('votes.type', Vote::RATED_TYPES)
            ->whereNotNull('votes.score')
            ->orderBy('items.id')
            ->select(['items.id', 'items.category_id', 'items.released_at', 'items.attributes', 'items.vote_avg', 'items.vote_count'])
            ->selectRaw('CAST(votes.score * 10 AS integer) AS user_rating')
            ->get();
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
                'percentage' => (int) round($titles * 100 / $items->count()),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Item>  $items
     * @return array<int, array{name: string, titles: int, average: float}>
     */
    private function favoriteGenres(Collection $items): array
    {
        $ratings = [];

        foreach ($items as $item) {
            foreach (array_unique($item->getAttribute('attributes')['genres'] ?? []) as $genre) {
                $ratings[$genre][] = $item->user_rating;
            }
        }

        return $this->favorites($ratings)
            ->take((int) config('dna.favorites.genres_limit', 5))
            ->map(fn (array $group) => ['name' => (string) $group['key'], 'titles' => $group['titles'], 'average' => $group['average']])
            ->all();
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
     * Grupos que gustan, del más al menos. La nota media se reduce hacia el centro según cuántos títulos tiene el
     * grupo, para que dos dieces no ganen a veinte nueves. Un grupo que no pasa del centro no es un favorito.
     *
     * @param  array<int|string, array<int, int>>  $ratings  Notas de cada grupo.
     * @return Collection<int, array{key: int|string, titles: int, average: float, reduced: float}>
     */
    private function favorites(array $ratings): Collection
    {
        $center = (int) config('affinity.center', 60);
        $minTitles = (int) config('dna.favorites.min_titles', 2);
        $shrinkage = (int) config('dna.favorites.shrinkage', 5);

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
            })
            ->filter(fn (array $group) => $group['reduced'] > $center)
            ->sortBy([['reduced', 'desc'], ['titles', 'desc'], ['key', 'asc']])
            ->values();
    }

    /**
     * Las dos medias salen de los mismos títulos: así se comparan las notas y no qué ha visto cada uno.
     *
     * @param  Collection<int, Item>  $items  Títulos con votos suficientes de la comunidad.
     * @return array{average: float, community_average: float, titles: int, verdict: string}|null
     */
    private function community(Collection $items): ?array
    {
        if ($items->count() < (int) config('dna.comparison.min_titles', 5)) {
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
                abs($difference) <= (int) config('dna.comparison.similar_margin', 3) => self::SIMILAR,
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
     * @param  array<int, array{id: string, titles: int, percentage: int}>  $entries
     * @return Collection<int, array{category: Category, titles: int, percentage: int}>
     */
    private function hydrateCategories(array $entries): Collection
    {
        if ($entries === []) {
            return collect();
        }

        $categories = Category::query()->active()->findMany(array_column($entries, 'id'))->keyBy('id');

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
     * @param  array{item_id: string, rating: int}|null  $contrarian
     * @return array{item: Item, rating: int}|null
     */
    private function hydrateContrarian(?array $contrarian, ?User $viewer): ?array
    {
        if ($contrarian === null) {
            return null;
        }

        $item = Item::query()
            ->visible()
            ->with('category')
            ->when($viewer, fn ($query) => $query->with(['userVote' => fn ($vote) => $vote->where('user_id', $viewer->id)]))
            ->find($contrarian['item_id']);

        return $item === null ? null : ['item' => $item, 'rating' => $contrarian['rating']];
    }
}
