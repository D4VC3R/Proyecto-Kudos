<?php

namespace App\Catalog\Providers;

use App\Catalog\CatalogItemData;
use App\Catalog\Clients\TmdbClient;
use App\Catalog\Support\Qid;
use App\Catalog\Support\Sources;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Locale;
use UnexpectedValueException;

/**
 * Base común de los proveedores de TMDB (películas y series): mapeo al DTO, imágenes, géneros en
 * español cacheados y paginación de los listados. Nunca devuelve el payload en bruto (términos de TMDB)
 * ni la sinopsis en inglés: TmdbClient pide es-ES por defecto y un overview vacío se queda en null.
 *
 * Cada subclase define estas constantes:
 * - MEDIA_TYPE: 'movie' o 'tv', prefijo del external_id y segmento de las rutas de TMDB.
 * - CATEGORY_SLUG: categoría de Kudos.
 * - TITLE_FIELD, ORIGINAL_TITLE_FIELD y RELEASE_DATE_FIELD: campos del payload, que cambian entre películas y series.
 * - DETAIL_APPENDS: append_to_response del detalle.
 * - NEW_LISTS: listados de fetchNew(), en orden de prioridad.
 */
abstract class AbstractTmdbProvider implements CatalogProvider
{
    use NormalizesProviderPayload;

    public const SITE_URL = 'https://www.themoviedb.org';

    public const IMAGE_BASE_URL = 'https://image.tmdb.org/t/p';

    public const POSTER_SIZE = 'w780';

    /** Las carátulas pequeñas de títulos que no están en Kudos. */
    public const POSTER_THUMB_SIZE = 'w185';

    public const BANNER_SIZE = 'w1280';

    public const GALLERY_THUMB_SIZE = 'w780';

    public const GALLERY_LARGE_SIZE = 'w1280';

    /** Los logotipos se ven a 40 px. */
    public const WATCH_PROVIDER_LOGO_SIZE = 'w92';

    public const MAX_CAST = 10;

    /**
     * Idiomas de los vídeos que se piden. Tienen que ir en la misma petición que el detalle, antes de saber el idioma
     * original, así que están los de casi todo el catálogo de TMDB. No caben todos: con sus 187 idiomas responde sin vídeos.
     */
    public const VIDEO_LANGUAGES = 'es,en,ja,ko,fr,de,it,pt,zh,cn,hi,ta,te,ml,kn,tr,ru,uk,pl,nl,sv,da,no,fi,is,cs,sk,hu,ro,el,'
        .'sr,hr,bg,he,ar,fa,th,id,tl,vi,ca,gl,eu';

    /** Máximo de candidatos de search() (pipeline §3: ~10). */
    public const SEARCH_LIMIT = 10;

    /** Región de los listados de novedades y de «Dónde verla» (fuentes-externas §4). */
    public const REGION = 'ES';

    /** TMDB no sirve páginas por encima de la 500. */
    protected const MAX_PAGES = 500;

    public function __construct(protected readonly TmdbClient $client) {}

    /**
     * Atributos que solo trae el detalle (sin year ni genres, que pone toData()).
     * Los valores null, '' o [] se descartan después.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    abstract protected function detailAttributes(array $payload): array;

    /**
     * Dirección o creación y reparto, del detalle.
     *
     * @param  array<string, mixed>  $payload
     * @return list<array{id: int, name: string, photo_path: ?string, role: string, character: ?string, position: int}>
     */
    abstract protected function people(array $payload): array;

    public function key(): string
    {
        return Sources::TMDB;
    }

    /** true si el external_id lleva el prefijo de este proveedor ('movie:{id}' o 'tv:{id}'). No hace peticiones. */
    public function recognizes(string $externalId): bool
    {
        return preg_match('/^'.static::MEDIA_TYPE.':[1-9]\d*$/', $externalId) === 1;
    }

    /**
     * Candidatos de la búsqueda (parciales: los del listado de TMDB, sin wikidataId ni detalle).
     *
     * @return list<CatalogItemData>
     */
    public function search(string $query): array
    {
        $query = trim($query);

        if ($query === '') {
            return [];
        }

        $results = $this->client
            ->get('search/'.static::MEDIA_TYPE, ['query' => $query, 'include_adult' => 'false'])
            ->throw()
            ->json('results');

        if (! is_array($results)) {
            return [];
        }

        return array_slice($this->mapListResults($results), 0, self::SEARCH_LIMIT);
    }

    /**
     * Títulos en inglés de los resultados de una búsqueda, por external_id. Solo sirven para comparar: nunca se guardan.
     *
     * @return array<string, string>
     */
    public function searchEnglishTitles(string $query): array
    {
        $results = $this->client
            ->get('search/'.static::MEDIA_TYPE, ['language' => 'en-US', 'query' => $query, 'include_adult' => 'false'])
            ->throw()
            ->json('results');

        return collect($results)
            ->mapWithKeys(fn (array $result) => [static::MEDIA_TYPE.":{$result['id']}" => (string) ($result[static::TITLE_FIELD] ?? '')])
            ->all();
    }

    /**
     * Títulos de este tipo en la respuesta de find/{id}, que trae juntas las películas y las series.
     *
     * @param  array<mixed>  $payload
     * @return list<CatalogItemData>
     */
    public function fromFindResponse(array $payload): array
    {
        return $this->mapListResults($payload[static::MEDIA_TYPE.'_results'] ?? []);
    }

    /**
     * Ficha completa en español. 404 → null; cualquier otro error lanza RequestException, para que
     * un fallo temporal nunca se confunda con "ya no existe".
     */
    public function fetch(string $externalId): ?CatalogItemData
    {
        $id = $this->tmdbId($externalId);

        $response = $this->client->get(static::MEDIA_TYPE."/{$id}", [
            'append_to_response' => static::DETAIL_APPENDS,
            'include_image_language' => 'null', // las que no llevan texto
            'include_video_language' => self::VIDEO_LANGUAGES,
        ]);

        if ($response->notFound()) {
            return null;
        }

        $payload = $response->throw()->json();

        if (! is_array($payload) || ! isset($payload['id'])) {
            throw new UnexpectedValueException("TMDB devolvió un detalle sin 'id' para '{$externalId}'.");
        }

        $data = $this->toData(
            $payload,
            $this->names($payload['genres'] ?? []),
            $this->detailAttributes($payload),
            $this->wikidataId($payload),
        );

        if ($data === null) {
            throw new UnexpectedValueException("TMDB devolvió un detalle sin título para '{$externalId}'.");
        }

        return $data;
    }

    /**
     * Plataformas de un título, sin pedir el resto de la ficha. Vacío si no tiene en España o si TMDB ya no tiene el
     * título: de desactivarlo se encarga el refresco de la ficha.
     *
     * @return array<string, mixed> como CatalogItemData::$watchProviders
     */
    public function fetchWatchProviders(string $externalId): array
    {
        $response = $this->client->get(static::MEDIA_TYPE."/{$this->tmdbId($externalId)}/watch/providers");

        if ($response->notFound()) {
            return [];
        }

        return $this->watchProviders($response->throw()->json())
            ?? throw new UnexpectedValueException("TMDB devolvió unas plataformas sin 'results' para '{$externalId}'.");
    }

    public function fetchNew(): iterable
    {
        return InterleavedPager::take(
            static::NEW_LISTS,
            function (string $path, int $page) {
                $response = $this->client->get($path, ['page' => $page + 1, 'region' => self::REGION])->throw();
                $results = $response->json('results');
                $results = array_filter(is_array($results) ? $results : [], 'is_array');
                // Sin id o sin título no hay ficha: se descartan aquí para no gastar una petición de detalle.
                $ids = array_map(fn (array $result) => $this->toData($result, [], [], null)?->externalId, $results);

                return [array_filter($ids), $results === [] || $page + 1 >= (int) $response->json('total_pages', 1)];
            },
            self::MAX_PAGES,
        );
    }

    /**
     * @param  array<mixed>  $results
     * @return list<CatalogItemData>
     */
    protected function mapListResults(array $results): array
    {
        $results = array_filter($results, 'is_array');
        $genreMap = array_filter(array_column($results, 'genre_ids')) === [] ? [] : $this->genreNamesById();
        $items = [];

        foreach ($results as $result) {
            $ids = array_filter((array) ($result['genre_ids'] ?? []), is_int(...));
            $genres = array_values(array_unique(array_filter(array_map(fn (int $id) => $genreMap[$id] ?? null, $ids))));
            $items[] = $this->toData($result, $genres, [], null);
        }

        return array_values(array_filter($items));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $genres
     * @param  array<string, mixed>  $extraAttributes
     */
    protected function toData(array $payload, array $genres, array $extraAttributes, ?string $wikidataId): ?CatalogItemData
    {
        $id = $this->positiveInt($payload['id'] ?? null);
        $originalTitle = $this->text($payload[static::ORIGINAL_TITLE_FIELD] ?? null);
        $name = $this->text($payload[static::TITLE_FIELD] ?? null) ?? $originalTitle;

        if ($id === null || $name === null) {
            return null;
        }

        $sourceUrl = self::SITE_URL.'/'.static::MEDIA_TYPE."/{$id}";
        $description = $this->text($payload['overview'] ?? null);
        $releasedAt = $this->date($payload[static::RELEASE_DATE_FIELD] ?? null);

        $attributes = $this->withoutEmpty(array_merge([
            'year' => $releasedAt !== null ? (int) substr($releasedAt, 0, 4) : null,
            'genres' => $genres,
        ], $extraAttributes));

        return new CatalogItemData(
            provider: Sources::TMDB,
            externalId: static::MEDIA_TYPE.":{$id}",
            categorySlug: static::CATEGORY_SLUG,
            name: $name,
            originalTitle: $originalTitle,
            description: $description,
            descriptionSource: $description !== null ? Sources::TMDB : null,
            descriptionUrl: $description !== null ? $sourceUrl : null,
            releasedAt: $releasedAt,
            attributes: $attributes,
            popularity: is_numeric($payload['popularity'] ?? null) ? (float) $payload['popularity'] : 0.0,
            wikidataId: $wikidataId,
            sourceUrl: $sourceUrl,
            images: $this->images($payload, $sourceUrl),
            gallery: $this->gallery($payload),
            trailer: $this->trailer($payload),
            watchProviders: $this->watchProviders($payload['watch/providers'] ?? null),
            people: $this->people($payload),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{url: string, role: string, license: string, author: null, source_url: string}>
     */
    protected function images(array $payload, string $sourceUrl): array
    {
        $images = [];

        foreach ([['poster_path', self::POSTER_SIZE, 'poster'], ['backdrop_path', self::BANNER_SIZE, 'banner']] as [$field, $size, $role]) {
            $path = $this->tmdbImagePath($payload[$field] ?? null);

            if ($path !== null) {
                $images[] = $this->image(self::IMAGE_BASE_URL."/{$size}{$path}", $role, Sources::COPYRIGHT_IMAGE_LICENSE, null, $sourceUrl);
            }
        }

        return $images;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{thumb: string, large: string}>
     */
    protected function gallery(array $payload): array
    {
        return collect(data_get($payload, 'images.backdrops'))
            ->pluck('file_path')
            ->filter(fn ($path) => $this->tmdbImagePath($path) !== null && $path !== ($payload['backdrop_path'] ?? null))
            ->unique()
            ->take(CatalogItemData::MAX_GALLERY_IMAGES)
            ->map(fn (string $path) => [
                'thumb' => self::IMAGE_BASE_URL.'/'.self::GALLERY_THUMB_SIZE.$path,
                'large' => self::IMAGE_BASE_URL.'/'.self::GALLERY_LARGE_SIZE.$path,
            ])
            ->values()
            ->all();
    }

    /**
     * El tráiler en español o, si no hay, en el idioma original o en inglés; dentro del mismo idioma, el oficial.
     *
     * @param  array<string, mixed>  $payload
     * @return array{youtube_id: string, name: ?string, language: ?string}|null
     */
    protected function trailer(array $payload): ?array
    {
        $languages = ['es', $payload['original_language'] ?? null, 'en'];

        $video = collect(data_get($payload, 'videos.results'))
            ->filter(fn ($video) => ($video['type'] ?? null) === 'Trailer'
                && ($video['site'] ?? null) === 'YouTube'
                && $this->isYoutubeId($video['key'] ?? null)
                && in_array($video['iso_639_1'] ?? '', $languages, true))
            ->sortBy(fn (array $video) => [array_search($video['iso_639_1'], $languages, true), ! ($video['official'] ?? false)])
            ->first();

        return $video === null ? null : [
            'youtube_id' => $video['key'],
            'name' => $this->text($video['name'] ?? null),
            'language' => $video['iso_639_1'],
        ];
    }

    /**
     * Las plataformas de España, por grupos. null si la respuesta no las trae, como la de los listados.
     *
     * @return array<string, mixed>|null como CatalogItemData::$watchProviders
     */
    protected function watchProviders(mixed $payload): ?array
    {
        if (! is_array($payload['results'] ?? null)) {
            return null;
        }

        $region = $payload['results'][self::REGION] ?? [];
        $link = $this->text($region['link'] ?? null);
        $groups = [
            'subscription' => $this->platforms($region['flatrate'] ?? []),
            'free' => $this->platforms([...$region['free'] ?? [], ...$region['ads'] ?? []]),
            'rent' => $this->platforms($region['rent'] ?? []),
            'buy' => $this->platforms($region['buy'] ?? []),
        ];

        return $link === null || array_filter($groups) === [] ? [] : ['link' => $link, ...$groups];
    }

    /**
     * @param  list<array<string, mixed>>  $platforms
     * @return list<array{id: int, name: string, logo_url: ?string}>
     */
    private function platforms(array $platforms): array
    {
        return collect($platforms)
            ->filter(fn (array $platform) => $this->positiveInt($platform['provider_id'] ?? null) !== null && $this->text($platform['provider_name'] ?? null) !== null)
            ->unique('provider_id')
            ->sortBy('display_priority')
            ->map(function (array $platform) {
                $logo = $this->tmdbImagePath($platform['logo_path'] ?? null);

                return [
                    'id' => $platform['provider_id'],
                    'name' => $this->text($platform['provider_name']),
                    'logo_url' => $logo === null ? null : self::IMAGE_BASE_URL.'/'.self::WATCH_PROVIDER_LOGO_SIZE.$logo,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Las personas de una lista de TMDB con el mismo papel, por su orden y sin repetir.
     *
     * @return list<array{id: int, name: string, photo_path: ?string, role: string, character: ?string, position: int}>
     */
    protected function peopleWithRole(string $role, mixed $list, ?int $max = null): array
    {
        return collect($list)
            ->filter(fn ($person) => $this->positiveInt($person['id'] ?? null) !== null && $this->text($person['name'] ?? null) !== null)
            ->sortBy('order')
            ->unique('id')
            ->take($max ?? PHP_INT_MAX)
            ->values()
            ->map(fn (array $person, int $position) => [
                'id' => $this->positiveInt($person['id']),
                'name' => $this->text($person['name']),
                'photo_path' => $this->tmdbImagePath($person['profile_path'] ?? null),
                'role' => $role,
                // En las series, un personaje por papel (aggregate_credits).
                'character' => $this->text($person['character'] ?? data_get($person, 'roles.0.character')),
                'position' => $position,
            ])
            ->all();
    }

    /**
     * Mapa id => nombre de los géneros en español, cacheado (catalog.providers.tmdb.genres_cache_days).
     *
     * @return array<int, string>
     */
    protected function genreNamesById(): array
    {
        return Cache::remember(
            'catalog:tmdb:genres:'.static::MEDIA_TYPE.':'.TmdbClient::LANGUAGE,
            now()->addDays(config('catalog.providers.tmdb.genres_cache_days')),
            fn () => collect($this->client->get('genre/'.static::MEDIA_TYPE.'/list')->throw()->json('genres'))
                ->filter(fn ($genre) => is_array($genre) && is_int($genre['id'] ?? null))
                ->mapWithKeys(fn (array $genre) => [$genre['id'] => $this->text($genre['name'] ?? null)])
                ->filter()
                ->all(),
        );
    }

    /** Valida el prefijo del external_id ('movie:603') y devuelve el id numérico de TMDB. */
    protected function tmdbId(string $externalId): int
    {
        if (! $this->recognizes($externalId)) {
            $type = static::MEDIA_TYPE;

            throw new InvalidArgumentException("El external_id '{$externalId}' no es de TMDB {$type} (se esperaba '{$type}:{id}').");
        }

        return (int) Str::after($externalId, ':');
    }

    /** @param  array<string, mixed>  $payload */
    protected function wikidataId(array $payload): ?string
    {
        $qid = data_get($payload, 'external_ids.wikidata_id');

        return Qid::isValid($qid) ? $qid : null;
    }

    /**
     * Países en español con intl; si intl no conoce el código se omite (nunca el nombre en inglés de TMDB).
     *
     * @return list<string>
     */
    protected function countryNames(mixed $countries): array
    {
        $names = [];

        foreach (is_array($countries) ? $countries : [] as $country) {
            $code = is_array($country) ? ($country['iso_3166_1'] ?? null) : null;

            if (! is_string($code) || preg_match('/^[A-Za-z]{2}$/', $code) !== 1) {
                continue;
            }

            $display = Locale::getDisplayRegion('-'.strtoupper($code), 'es');

            if ($display !== '' && $display !== strtoupper($code) && ! in_array($display, $names, true)) {
                $names[] = $display;
            }
        }

        return $names;
    }

    /** Idioma original en español con intl ('en' → 'Inglés'); null si intl no lo conoce. */
    protected function languageName(mixed $code): ?string
    {
        if (! is_string($code) || preg_match('/^[a-z]{2,3}$/', $code) !== 1) {
            return null;
        }

        $name = Locale::getDisplayLanguage($code, 'es');

        return $name !== '' && $name !== $code ? Str::ucfirst($name) : null;
    }
}
