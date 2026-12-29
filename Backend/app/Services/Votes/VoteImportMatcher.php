<?php

namespace App\Services\Votes;

use App\Catalog\CatalogItemData;
use App\Catalog\CatalogProviderRegistry;
use App\Catalog\Clients\TmdbClient;
use App\Catalog\Providers\AbstractTmdbProvider;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemSource;
use App\Models\VoteImportRow;
use Closure;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Str;

/**
 * Busca el título de una fila importada: por su ID en la fuente, por su ID de IMDb en TMDB o, sin ninguno, por
 * título, año y categoría en el catálogo de Kudos y después en la fuente externa. Si varias candidatas encajan igual de
 * bien, no elige ninguna.
 *
 * Un fallo temporal de la fuente se propaga para que el job reintente: aquí nunca se convierte en «no encontrada».
 *
 * @phpstan-type Candidate array{category: string, external_id: ?string, item_id: ?string, name: string, year: ?int, thumb: ?string}
 */
class VoteImportMatcher
{
    public const MAX_CANDIDATES = 5;

    /** Títulos parecidos que se leen del catálogo antes de compararlos normalizados. */
    private const CATALOG_LIMIT = 50;

    /** Diferencia de año de una candidata que no indica el suyo: vale para sugerirla, no para darla por buena. */
    private const UNKNOWN_YEAR = 2;

    /** @var list<string>|null */
    private ?array $searchableCategories = null;

    public function __construct(
        private readonly CatalogProviderRegistry $registry,
        private readonly TmdbClient $tmdb,
    ) {}

    /**
     * @param  array<string, mixed>  $ratedItemIds  Ítems con un voto del usuario que la fila no puede cambiar, como claves
     * @return array<string, mixed> Atributos con los que se actualiza la fila
     */
    public function match(VoteImportRow $row, array $ratedItemIds): array
    {
        [$candidates, $certain] = match (true) {
            $row->external_id !== null => [$this->findByExternalId($row), true],
            $row->imdb_id !== null => [$this->findByImdbId($row->imdb_id), true],
            default => $this->findByTitle($row),
        };

        if ($candidates === []) {
            return ['status' => VoteImportRow::STATUS_NOT_FOUND];
        }

        $candidates = array_map(fn (array $candidate) => array_diff_key($candidate, ['titles' => true]), $candidates);

        return $certain && count($candidates) === 1
            ? self::attributesFor($candidates[0], isset($ratedItemIds[$candidates[0]['item_id'] ?? '']))
            : ['status' => VoteImportRow::STATUS_DOUBTFUL, 'candidates' => $candidates];
    }

    /**
     * @param  Candidate  $candidate
     * @return array<string, mixed>
     */
    public static function attributesFor(array $candidate, bool $alreadyRated): array
    {
        return [
            'status' => $alreadyRated ? VoteImportRow::STATUS_ALREADY_RATED : VoteImportRow::STATUS_FOUND,
            'category' => $candidate['category'],
            'item_id' => $candidate['item_id'],
            'external_id' => $candidate['external_id'],
            'match' => ['name' => $candidate['name'], 'year' => $candidate['year'], 'thumb' => $candidate['thumb']],
        ];
    }

    /**
     * Con su ID en la fuente ya se sabe qué título es: solo falta ver si está en Kudos, o si se ha retirado.
     *
     * @return list<array<string, mixed>>
     */
    private function findByExternalId(VoteImportRow $row): array
    {
        if (! in_array($row->category, $this->searchableCategories(), true)) {
            return [];
        }

        $itemId = ItemSource::query()
            ->where('provider', $this->registry->forCategory($row->category)->key())
            ->where('external_id', $row->external_id)
            ->value('item_id');

        if ($itemId === null) {
            return [[
                'category' => $row->category,
                'external_id' => $row->external_id,
                'item_id' => null,
                ...($row->match ?? ['name' => $row->title, 'year' => $row->year, 'thumb' => null]),
            ]];
        }

        $item = Item::query()->visible()->with('category:id,slug')->find($itemId);

        return $item === null ? [] : [['external_id' => $row->external_id] + $this->itemCandidate($item, null)];
    }

    /** @return list<array<string, mixed>> */
    private function findByImdbId(string $imdbId): array
    {
        $payload = $this->ask(fn () => $this->tmdb->get("find/{$imdbId}", ['external_source' => 'imdb_id'])->throw()->json());
        $candidates = [];

        foreach ($this->searchableCategories() as $slug) {
            $provider = $this->registry->forCategory($slug);

            if ($provider instanceof AbstractTmdbProvider) {
                array_push($candidates, ...$this->fromSource($slug, $provider->fromFindResponse($payload)));
            }
        }

        return array_slice($candidates, 0, self::MAX_CANDIDATES);
    }

    /** @return array{list<array<string, mixed>>, bool} Candidatas y si coinciden en título y año */
    private function findByTitle(VoteImportRow $row): array
    {
        $groups = $row->category !== null
            ? [[$row->category]]
            : [['peliculas', 'series'], ['videojuegos']];
        $similar = [];

        foreach ($groups as $group) {
            $slugs = array_values(array_intersect($group, $this->searchableCategories()));
            $inCatalog = $this->fromCatalog($row->title, $slugs);
            $best = $this->best($row, $inCatalog);

            // Sin año, o con uno distinto, el catálogo puede tener una versión y la fuente otra más probable.
            if ($best !== [] && $row->year !== null && $best[0]['year'] === $row->year) {
                return [$best, true];
            }

            $inSource = [];

            foreach ($slugs as $slug) {
                $results = $this->ask(fn () => $this->registry->forCategory($slug)->search($row->title));
                array_push($inSource, ...$this->fromSource($slug, $results));
            }

            // Del mismo ítem se conserva la candidata de la fuente: trae también sus títulos y su external_id.
            $candidates = collect([...$inSource, ...$inCatalog])
                ->unique(fn (array $candidate) => $candidate['item_id'] ?? $candidate['external_id'])
                ->values()->all();

            $best = $this->best($row, $candidates);

            if ($best === [] && $candidates !== []) {
                $candidates = $this->withEnglishTitles($row->title, $slugs, $candidates);
                $best = $this->best($row, $candidates);
            }

            if ($best !== []) {
                return [array_slice($best, 0, self::MAX_CANDIDATES), $this->yearDistance($row, $best[0]) < self::UNKNOWN_YEAR];
            }

            array_push($similar, ...array_filter($candidates, fn (array $candidate) => $this->yearDistance($row, $candidate) !== null));
        }

        return [array_slice($similar, 0, self::MAX_CANDIDATES), false];
    }

    /**
     * Candidatas con el mismo título y el año más cercano (±1).
     *
     * @param  list<array<string, mixed>>  $candidates
     * @return list<array<string, mixed>>
     */
    private function best(VoteImportRow $row, array $candidates): array
    {
        $title = $this->normalize($row->title);

        $byDistance = collect($candidates)
            ->filter(fn (array $candidate) => $this->yearDistance($row, $candidate) !== null
                && in_array($title, array_map($this->normalize(...), $candidate['titles']), true))
            ->groupBy(fn (array $candidate) => $this->yearDistance($row, $candidate))
            ->sortKeys();

        return $byDistance->first()?->all() ?? [];
    }

    /**
     * @param  array<string, mixed>  $candidate
     * @return int|null null si el año descarta la candidata
     */
    private function yearDistance(VoteImportRow $row, array $candidate): ?int
    {
        if ($row->year === null) {
            return 0;
        }

        if ($candidate['year'] === null) {
            return self::UNKNOWN_YEAR;
        }

        $distance = abs($row->year - $candidate['year']);

        return $distance <= 1 ? $distance : null;
    }

    /**
     * @param  list<string>  $slugs
     * @return list<array<string, mixed>>
     */
    private function fromCatalog(string $title, array $slugs): array
    {
        return Item::query()->visible()
            ->whereHas('category', fn ($category) => $category->whereIn('slug', $slugs))
            ->where(fn ($query) => $query->whereRaw('name % ?', [$title])->orWhereRaw('original_title % ?', [$title]))
            ->orderByRaw('GREATEST(similarity(name, ?), similarity(original_title, ?)) DESC', [$title, $title])
            ->with('category:id,slug')
            ->limit(self::CATALOG_LIMIT)
            ->get()
            ->map(fn (Item $item) => $this->itemCandidate($item, null))
            ->all();
    }

    /**
     * Las que ya están en Kudos llevan su item_id; las que están retiradas se descartan.
     *
     * @param  list<CatalogItemData>  $results
     * @return list<array<string, mixed>>
     */
    private function fromSource(string $slug, array $results): array
    {
        $itemIds = ItemSource::query()
            ->where('provider', $this->registry->forCategory($slug)->key())
            ->whereIn('external_id', array_map(fn (CatalogItemData $data) => $data->externalId, $results))
            ->pluck('item_id', 'external_id');
        $items = Item::query()->visible()->whereKey($itemIds->values())->with('category:id,slug')->get()->keyBy('id');
        $candidates = [];

        foreach ($results as $data) {
            if (! $itemIds->has($data->externalId)) {
                $candidates[] = [
                    'category' => $slug,
                    'external_id' => $data->externalId,
                    'item_id' => null,
                    'name' => $data->name,
                    'year' => $data->attributes['year'] ?? null,
                    'thumb' => isset($data->images[0]) ? $this->smallImage($data->images[0]['url']) : null,
                    'titles' => array_filter([$data->name, $data->originalTitle]),
                ];
            } elseif ($item = $items->get($itemIds[$data->externalId])) {
                $candidates[] = $this->itemCandidate($item, $data);
            }
        }

        return $candidates;
    }

    /** @return array<string, mixed> */
    private function itemCandidate(Item $item, ?CatalogItemData $data): array
    {
        return [
            'category' => $item->category->slug,
            'external_id' => $data?->externalId,
            'item_id' => $item->id,
            'name' => $item->name,
            'year' => $item->releaseYear(),
            'thumb' => $item->images[0]['variants']['thumb'] ?? null,
            'titles' => array_filter([$item->name, $item->original_title, $data?->name, $data?->originalTitle]),
        ];
    }

    /**
     * Los archivos suelen llevar el título en inglés y TMDB responde con el español y el original: sin esto, casi
     * todo el cine que no es ni inglés ni español quedaría como dudoso.
     *
     * @param  list<string>  $slugs
     * @param  list<array<string, mixed>>  $candidates
     * @return list<array<string, mixed>>
     */
    private function withEnglishTitles(string $title, array $slugs, array $candidates): array
    {
        $titles = [];

        foreach ($slugs as $slug) {
            $provider = $this->registry->forCategory($slug);

            if ($provider instanceof AbstractTmdbProvider) {
                $titles += $this->ask(fn () => $provider->searchEnglishTitles($title));
            }
        }

        return array_map(function (array $candidate) use ($titles) {
            $candidate['titles'][] = $titles[$candidate['external_id'] ?? ''] ?? '';

            return $candidate;
        }, $candidates);
    }

    /**
     * Una consulta que la fuente rechaza no se arregla reintentando: cuenta como sin resultados.
     *
     * @param  Closure(): mixed  $request
     * @return array<mixed>
     */
    private function ask(Closure $request): array
    {
        try {
            return $request() ?? [];
        } catch (RequestException $e) {
            if (in_array($e->response->status(), [400, 404, 422], true)) {
                return [];
            }

            throw $e;
        }
    }

    /** @return list<string> */
    private function searchableCategories(): array
    {
        return $this->searchableCategories ??= Category::query()->active()
            ->whereIn('slug', array_filter($this->registry->categorySlugs(), $this->registry->supportsOnDemand(...)))
            ->pluck('slug')->all();
    }

    /** Las listas de la importación muestran muchas carátulas pequeñas: no hace falta el tamaño que se guarda en Kudos. */
    private function smallImage(string $url): string
    {
        return str_replace(['/'.AbstractTmdbProvider::POSTER_SIZE.'/', '/t_1080p/'], ['/'.AbstractTmdbProvider::POSTER_THUMB_SIZE.'/', '/t_cover_big/'], $url);
    }

    /** Un título sin letras latinas que transliterar se compara tal cual. */
    private function normalize(string $title): string
    {
        return VoteFileReader::normalize($title) ?: Str::lower(Str::squish($title));
    }
}
