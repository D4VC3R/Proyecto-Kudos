<?php

namespace App\Catalog\Providers;

use App\Catalog\CatalogItemData;
use App\Catalog\Clients\IgdbClient;
use App\Catalog\Clients\SteamStoreClient;
use App\Catalog\Clients\WikidataClient;
use App\Catalog\Support\SoftFail;
use App\Catalog\Support\Sources;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * Proveedor de videojuegos (IGDB): ficha, imágenes, géneros y plataformas traducidos. La descripción
 * no viene de IGDB (su summary/storyline solo está en inglés y no se pide ni se guarda, fuentes-externas §1.8):
 * se toma de la tienda de Steam si el juego tiene appid y la tienda está en español; si solo está en inglés,
 * queda como descripción de respaldo (último recurso de la cadena del DescriptionResolver). El QID de Wikidata
 * se busca aquí por el slug de IGDB (P5794) o por el appid de Steam (P1733), porque el importador también lo necesita.
 */
final class IgdbGameProvider implements CatalogProvider
{
    use NormalizesProviderPayload;

    public const CATEGORY_SLUG = 'videojuegos';

    public const SITE_URL = 'https://www.igdb.com/games/';

    public const IMAGE_BASE_URL = 'https://images.igdb.com/igdb/image/upload';

    /**
     * t_1080p encaja la imagen en 1920×1080 sin recortarla: la portada llega a unos 810 px de ancho, lo que
     * pide la columna del póster de la ficha (360 px) en pantallas de densidad 2; t_cover_big (264 px) se veía
     * pixelada. MediaManager reduce después a thumb (400) y banner (1280), y nunca amplía.
     */
    public const POSTER_SIZE = 't_1080p';

    /** Captura a 1920×1080 para que la variante banner llegue a sus 1280 px (t_screenshot_big da 940). */
    public const BANNER_SIZE = 't_1080p';

    public const GALLERY_THUMB_SIZE = 't_screenshot_med';

    public const GALLERY_LARGE_SIZE = 't_1080p';

    public const SEARCH_LIMIT = 10;

    public const MAX_DEVELOPERS = 3;

    /** ID de Steam en /external_game_sources (el campo category de external_games está deprecado). */
    public const STEAM_EXTERNAL_GAME_SOURCE = 1;

    /** game_type que entran: juego principal, expansión independiente, remake, remaster y juego ampliado (fuera DLC, mods, bundles, packs, episodios, ports…). */
    public const GAME_TYPES = [0, 4, 8, 9, 10];

    /** Ventana de novedades de fetchNew(): lanzamientos de los últimos y de los próximos N días. */
    public const NEW_WINDOW_DAYS = 90;

    /** Propiedades de Wikidata para encontrar el QID (fuentes-externas §4). */
    public const WIKIDATA_IGDB_PROPERTY = 'P5794';

    public const WIKIDATA_STEAM_PROPERTY = 'P1733';

    /** Nunca se piden summary ni storyline (solo en inglés, fuentes-externas §1.8). */
    public const FIELDS = 'name,slug,first_release_date,cover.image_id,screenshots.image_id,artworks.image_id,'
        .'videos.name,videos.video_id,genres.name,platforms.name,'
        .'involved_companies.company.name,involved_companies.developer,hypes,total_rating_count,'
        .'external_games.external_game_source,external_games.uid';

    /** attribute_schema de `videojuegos` (lo siembra CategorySeeder y la migración de activación). */
    public const ATTRIBUTE_SCHEMA = [
        ['key' => 'year', 'label' => 'Año', 'type' => 'integer', 'filterable' => true, 'show_in_card' => true],
        ['key' => 'genres', 'label' => 'Géneros', 'type' => 'tags', 'filterable' => true, 'show_in_card' => true],
        ['key' => 'platforms', 'label' => 'Plataformas', 'type' => 'tags', 'filterable' => true, 'show_in_card' => false],
        ['key' => 'developers', 'label' => 'Desarrollo', 'type' => 'tags', 'filterable' => false, 'show_in_card' => false],
    ];

    protected const PAGE_SIZE = 50;

    protected const MAX_PAGES = 20;

    public function __construct(
        private readonly IgdbClient $client,
        private readonly SteamStoreClient $steam,
        private readonly WikidataClient $wikidata,
    ) {}

    public function key(): string
    {
        return Sources::IGDB;
    }

    /** El external_id de IGDB es su ID numérico. */
    public function recognizes(string $externalId): bool
    {
        return preg_match('/^[1-9]\d*$/', $externalId) === 1;
    }

    /**
     * Candidatos de la búsqueda (parciales: sin Steam, sin Wikidata y sin descripción).
     *
     * @return list<CatalogItemData>
     */
    public function search(string $query): array
    {
        $query = trim(str_replace(['"', '\\'], ' ', $query));

        if ($query === '') {
            return [];
        }

        $rows = $this->client
            ->query('games', 'search "'.$query.'"; fields '.self::FIELDS.'; where '.$this->baseFilter().'; limit '.self::SEARCH_LIMIT.';')
            ->throw()
            ->json();

        if (! is_array($rows)) {
            return [];
        }

        return array_slice($this->mapGames($rows), 0, self::SEARCH_LIMIT);
    }

    /**
     * Ficha completa. IGDB responde [] cuando el ID no existe (su "404") → null; cualquier otro error lanza
     * RequestException, para que un fallo temporal nunca se confunda con "ya no existe". Hace una sola petición
     * a Steam (la descripción) y, como mucho, dos búsquedas del QID en Wikidata.
     */
    public function fetch(string $externalId): ?CatalogItemData
    {
        if (! $this->recognizes($externalId)) {
            throw new InvalidArgumentException("El external_id '{$externalId}' no es de IGDB (se esperaba el ID numérico).");
        }

        $id = (int) $externalId;

        $response = $this->client->query('games', 'fields '.self::FIELDS."; where id = {$id}; limit 1;");

        if ($response->notFound()) {
            return null;
        }

        $rows = $response->throw()->json();

        if (! is_array($rows)) {
            throw new UnexpectedValueException("IGDB devolvió una respuesta inesperada para '{$externalId}'.");
        }

        if ($rows === [] || ! is_array($rows[0] ?? null)) {
            return null;
        }

        $game = $rows[0];
        $appId = $this->steamAppId($game);

        [$description, $fallback] = $this->steamDescription($appId);
        $wikidataId = $this->findWikidataId($this->text($game['slug'] ?? null), $appId);

        $data = $this->toData($game, $description, $fallback, $wikidataId);

        if ($data === null) {
            throw new UnexpectedValueException("IGDB devolvió un juego sin nombre para '{$externalId}'.");
        }

        return $data;
    }

    /** Novedades (últimos y próximos NEW_WINDOW_DAYS días) y populares. */
    public function fetchNew(): iterable
    {
        $from = now()->subDays(self::NEW_WINDOW_DAYS)->getTimestamp();
        $to = now()->addDays(self::NEW_WINDOW_DAYS)->getTimestamp();
        $base = $this->baseFilter();

        return InterleavedPager::take(
            [
                "where {$base} & first_release_date >= {$from} & first_release_date <= {$to} & (hypes > 0 | total_rating_count > 0); sort hypes desc;",
                "where {$base} & total_rating_count > 0; sort total_rating_count desc;",
            ],
            function (string $clause, int $page) {
                $offset = $page * self::PAGE_SIZE;

                $rows = $this->client
                    ->query('games', "fields name; {$clause} limit ".self::PAGE_SIZE."; offset {$offset};")
                    ->throw()
                    ->json();
                $rows = is_array($rows) ? $rows : [];

                return [array_column($this->mapGames($rows), 'externalId'), count($rows) < self::PAGE_SIZE];
            },
            self::MAX_PAGES,
        );
    }

    private function baseFilter(): string
    {
        return 'game_type = ('.implode(',', self::GAME_TYPES).') & version_parent = null';
    }

    /**
     * @param  array<mixed>  $rows
     * @return list<CatalogItemData>
     */
    private function mapGames(array $rows): array
    {
        $items = [];

        foreach ($rows as $row) {
            $data = is_array($row) ? $this->toData($row, null, null, null) : null;

            if ($data !== null) {
                $items[] = $data;
            }
        }

        return $items;
    }

    /** @param  array<string, mixed>  $game */
    private function toData(array $game, ?string $description, ?string $fallback, ?string $wikidataId): ?CatalogItemData
    {
        $id = $this->positiveInt($game['id'] ?? null);
        $name = $this->text($game['name'] ?? null);

        if ($id === null || $name === null) {
            return null;
        }

        $slug = $this->text($game['slug'] ?? null);
        $sourceUrl = $slug !== null ? self::SITE_URL.$slug : null;

        $timestamp = $game['first_release_date'] ?? null;
        $releasedAt = is_int($timestamp) ? gmdate('Y-m-d', $timestamp) : null;

        $attributes = $this->withoutEmpty([
            'year' => $releasedAt !== null ? (int) substr($releasedAt, 0, 4) : null,
            'genres' => $this->translate($this->names($game['genres'] ?? []), 'genre_translations'),
            'platforms' => $this->translate($this->names($game['platforms'] ?? []), 'platform_translations'),
            'developers' => $this->developers($game['involved_companies'] ?? []),
        ]);

        $appId = $this->steamAppId($game);
        $storeUrl = $appId !== null ? SteamStoreClient::storeUrl($appId) : null;

        return new CatalogItemData(
            provider: Sources::IGDB,
            externalId: (string) $id,
            categorySlug: self::CATEGORY_SLUG,
            name: $name,
            description: $description,
            descriptionSource: $description !== null ? Sources::STEAM : null,
            descriptionUrl: $description !== null ? $storeUrl : null,
            releasedAt: $releasedAt,
            attributes: $attributes,
            popularity: $this->popularity($game),
            wikidataId: $wikidataId,
            sourceUrl: $sourceUrl,
            images: $this->images($game, $sourceUrl),
            gallery: $this->gallery($game),
            trailer: $this->trailer($game),
            secondarySources: [Sources::STEAM => $appId !== null ? ['external_id' => $appId, 'url' => $storeUrl] : null],
            fallbackDescription: $fallback,
            fallbackDescriptionSource: $fallback !== null ? Sources::STEAM : null,
            // La página de la tienda en inglés, donde está ese texto; permite distinguirlo del español en la base.
            fallbackDescriptionUrl: $fallback !== null && $storeUrl !== null ? $storeUrl.'?l=english' : null,
        );
    }

    /**
     * Popularidad: la mayor entre hypes y total_rating_count. Un juego que aún no ha salido no tiene valoraciones,
     * y sus hypes (seguidores antes del lanzamiento) son la única señal de interés.
     *
     * @param  array<string, mixed>  $game
     */
    private function popularity(array $game): float
    {
        $values = array_filter([$game['hypes'] ?? null, $game['total_rating_count'] ?? null], is_numeric(...));

        return $values === [] ? 0.0 : (float) max(array_map(floatval(...), $values));
    }

    /**
     * @param  array<string, mixed>  $game
     * @return list<array{url: string, role: string, license: string, author: null, source_url: ?string}>
     */
    private function images(array $game, ?string $sourceUrl): array
    {
        $images = [];

        $cover = $this->imageId($game['cover'] ?? null);

        if ($cover !== null) {
            $images[] = $this->igdbImage(self::POSTER_SIZE, $cover, 'poster', $sourceUrl);
        }

        $banner = $this->bannerId($game);

        if ($banner !== null) {
            $images[] = $this->igdbImage(self::BANNER_SIZE, $banner, 'banner', $sourceUrl);
        }

        return $images;
    }

    /** @param  array<string, mixed>  $game */
    private function bannerId(array $game): ?string
    {
        return $this->imageId(data_get($game, 'screenshots.0'));
    }

    /**
     * Primero las capturas y después las ilustraciones.
     *
     * @param  array<string, mixed>  $game
     * @return list<array{thumb: string, large: string}>
     */
    private function gallery(array $game): array
    {
        return collect($game['screenshots'] ?? [])
            ->concat($game['artworks'] ?? [])
            ->map($this->imageId(...))
            ->filter()
            ->diff([$this->bannerId($game)])
            ->unique()
            ->take(CatalogItemData::MAX_GALLERY_IMAGES)
            ->map(fn (string $imageId) => [
                'thumb' => self::IMAGE_BASE_URL.'/'.self::GALLERY_THUMB_SIZE."/{$imageId}.jpg",
                'large' => self::IMAGE_BASE_URL.'/'.self::GALLERY_LARGE_SIZE."/{$imageId}.jpg",
            ])
            ->values()
            ->all();
    }

    /**
     * El que se llama «Trailer» o, si no, el primero. IGDB no dice el idioma ni el sitio, pero sus vídeos son de YouTube:
     * un ID con otro formato es de otro sitio.
     *
     * @param  array<string, mixed>  $game
     * @return array{youtube_id: string, name: ?string, language: ?string}|null
     */
    private function trailer(array $game): ?array
    {
        $videos = collect($game['videos'] ?? [])->filter(fn ($video) => $this->isYoutubeId($video['video_id'] ?? null));
        $video = $videos->firstWhere('name', 'Trailer') ?? $videos->first();

        return $video === null ? null : [
            'youtube_id' => $video['video_id'],
            'name' => $this->text($video['name'] ?? null),
            'language' => null,
        ];
    }

    /** @return array{url: string, role: string, license: string, author: null, source_url: ?string} */
    private function igdbImage(string $size, string $imageId, string $role, ?string $sourceUrl): array
    {
        return $this->image(self::IMAGE_BASE_URL."/{$size}/{$imageId}.jpg", $role, Sources::COPYRIGHT_IMAGE_LICENSE, null, $sourceUrl);
    }

    private function imageId(mixed $image): ?string
    {
        $imageId = is_array($image) ? ($image['image_id'] ?? null) : null;

        return is_string($imageId) && preg_match('/^[A-Za-z0-9_]+$/', $imageId) === 1 ? $imageId : null;
    }

    /**
     * @param  mixed  $companies  involved_companies de IGDB
     * @return list<string>
     */
    private function developers(mixed $companies): array
    {
        $developers = array_filter(
            is_array($companies) ? $companies : [],
            fn ($entry) => is_array($entry) && ($entry['developer'] ?? false) === true,
        );

        return $this->names(array_column($developers, 'company'), self::MAX_DEVELOPERS);
    }

    /** Appid de Steam: el uid de la primera external_game cuya fuente es Steam. */
    private function steamAppId(array $game): ?string
    {
        $externals = $game['external_games'] ?? null;

        foreach (is_array($externals) ? $externals : [] as $external) {
            if (! is_array($external) || ($external['external_game_source'] ?? null) !== self::STEAM_EXTERNAL_GAME_SOURCE) {
                continue;
            }

            $uid = $external['uid'] ?? null;

            if ((is_string($uid) || is_int($uid)) && preg_match('/^[1-9]\d*$/', (string) $uid) === 1) {
                return (string) $uid;
            }
        }

        return null;
    }

    /**
     * Descripción de la tienda de Steam: [en español, de respaldo en inglés]. Una sola petición por juego.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function steamDescription(?string $appId): array
    {
        $details = $appId === null ? null : SoftFail::orNull(
            fn () => $this->steam->appDetails($appId),
            'Catálogo: no se pudo consultar Steam; se sigue sin su descripción.',
            ['appid' => $appId],
        );
        $text = $details['short_description'] ?? null;

        if ($text === null) {
            return [null, null];
        }

        // Con l=spanish Steam devuelve el inglés sin avisar si no hay traducción: se detecta con supported_languages.
        return SteamStoreClient::supportsSpanish($details['supported_languages'] ?? null) ? [$text, null] : [null, $text];
    }

    /** QID de Wikidata: primero por el slug de IGDB (P5794) y, si no, por el appid de Steam (P1733). */
    private function findWikidataId(?string $slug, ?string $appId): ?string
    {
        return $this->wikidataByStatement(self::WIKIDATA_IGDB_PROPERTY, $slug)
            ?? $this->wikidataByStatement(self::WIKIDATA_STEAM_PROPERTY, $appId);
    }

    private function wikidataByStatement(string $property, ?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        // El fallo no se cachea: el siguiente refresco lo reintenta.
        return SoftFail::orNull(
            fn () => SoftFail::rememberNullable(
                "catalog:wikidata:statement:{$property}:".sha1($value),
                fn () => $this->wikidata->findByStatement($property, $value),
            ),
            'Catálogo: no se pudo buscar el QID en Wikidata; se sigue sin él.',
            ['property' => $property, 'value' => $value],
        );
    }

    /**
     * Traduce los nombres con el mapa de config/catalog.php; lo que no está conserva su nombre original.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    private function translate(array $names, string $mapKey): array
    {
        $map = config("catalog.{$mapKey}.igdb");

        return array_values(array_unique(array_map(fn (string $name) => $map[$name] ?? $name, $names)));
    }
}
