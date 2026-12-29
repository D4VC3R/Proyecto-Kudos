<?php

namespace App\Catalog;

/**
 * DTO normalizado e inmutable que entregan los proveedores. Nunca contiene el payload en bruto de la fuente
 * (términos de TMDB).
 *
 * @param  array<string, mixed>  $attributes
 * @param  list<array{url: string, role: 'poster'|'banner', license: ?string, author: ?string, source_url: ?string}>  $images
 * @param  list<array{thumb: string, large: string}>|null  $gallery  se enlaza desde el CDN de la fuente, nunca se descarga; null si va aparte (SyncPlacePhotosJob): el ítem conserva la que tenía
 * @param  array{youtube_id: string, name: ?string, language: ?string}|null  $trailer
 * @param  list<array{name: string, is_world_heritage: bool, wikipedia_url: ?string, image_url: string, license: string, author: ?string, source_url: string}>|null  $landmarks  null si no se sabe: el ítem conserva los que tenía
 * @param  array{}|array{link: string, subscription: list<array{id: int, name: string, logo_url: ?string}>, free: list<array{id: int, name: string, logo_url: ?string}>, rent: list<array{id: int, name: string, logo_url: ?string}>, buy: list<array{id: int, name: string, logo_url: ?string}>}|null  $watchProviders  vacío si no hay plataformas; null si no se sabe: el ítem conserva las que tenía
 * @param  list<array{id: int, name: string, photo_path: ?string, role: string, character: ?string, position: int}>  $people
 * @param  array<string, array{external_id: string, url: ?string}|null>  $secondarySources  por proveedor; null si la ficha ya no la tiene
 */
final readonly class CatalogItemData
{
    public const MAX_GALLERY_IMAGES = 10;

    public function __construct(
        public string $provider, // 'tmdb'
        public string $externalId, // 'movie:603'
        public string $categorySlug, // 'peliculas'
        public string $name, // en español (o el original si no hay)
        public ?string $originalTitle = null,
        public ?string $description = null, // ya en español; null si no hay
        public ?string $descriptionSource = null, // 'tmdb' | 'steam' | 'wikipedia_es' | 'wikidata' | null
        public ?string $descriptionUrl = null,
        public ?string $releasedAt = null, // 'Y-m-d'
        public array $attributes = [], // claves según attribute_schema
        public float $popularity = 0.0,
        public ?string $wikidataId = null,
        public ?string $sourceUrl = null, // ficha pública en la fuente
        public array $images = [], // [['url', 'role' => 'poster'|'banner', 'license', 'author', 'source_url']]
        public ?array $gallery = [],
        public ?array $trailer = null,
        public ?array $landmarks = null,
        public ?array $watchProviders = null,
        public array $people = [],
        public array $secondarySources = [], // ['steam' => ['external_id' => '1145360', 'url' => '…']], nunca primarias
        public ?string $fallbackDescription = null, // Último recurso de la cadena (Steam en inglés)
        public ?string $fallbackDescriptionSource = null,
        public ?string $fallbackDescriptionUrl = null,
        // true si dos fichas del proveedor con el mismo QID son el mismo título: la nueva sustituye a la otra
        public bool $uniqueByWikidataId = false,
    ) {}

    /** Copia del DTO con otra descripción (DescriptionResolver); el resto de campos no cambia. */
    public function withDescription(?string $description, ?string $descriptionSource, ?string $descriptionUrl): self
    {
        return clone ($this, [
            'description' => $description,
            'descriptionSource' => $descriptionSource,
            'descriptionUrl' => $descriptionUrl,
        ]);
    }
}
