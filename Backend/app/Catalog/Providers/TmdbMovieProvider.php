<?php

namespace App\Catalog\Providers;

use App\Models\ItemCredit;

/**
 * Proveedor de la categoría `peliculas` con TMDB (external_id `movie:{id}`).
 */
final class TmdbMovieProvider extends AbstractTmdbProvider
{
    public const CATEGORY_SLUG = 'peliculas';

    protected const MEDIA_TYPE = 'movie';

    protected const TITLE_FIELD = 'title';

    protected const ORIGINAL_TITLE_FIELD = 'original_title';

    protected const RELEASE_DATE_FIELD = 'release_date';

    protected const DETAIL_APPENDS = 'external_ids,credits,images,videos,watch/providers';

    protected const NEW_LISTS = ['movie/now_playing', 'movie/upcoming', 'movie/popular'];

    public const MAX_DIRECTORS = 3;

    /** attribute_schema de `peliculas` (lo siembra una migración en categories.attribute_schema). */
    public const ATTRIBUTE_SCHEMA = [
        ['key' => 'year', 'label' => 'Año', 'type' => 'integer', 'filterable' => true, 'show_in_card' => true],
        ['key' => 'genres', 'label' => 'Géneros', 'type' => 'tags', 'filterable' => true, 'show_in_card' => true],
        ['key' => 'runtime', 'label' => 'Duración', 'type' => 'minutes', 'filterable' => false, 'show_in_card' => false],
        ['key' => 'directors', 'label' => 'Dirección', 'type' => 'tags', 'filterable' => false, 'show_in_card' => false],
        ['key' => 'countries', 'label' => 'Países', 'type' => 'tags', 'filterable' => false, 'show_in_card' => false],
        ['key' => 'original_language', 'label' => 'Idioma original', 'type' => 'string', 'filterable' => false, 'show_in_card' => false],
    ];

    protected function detailAttributes(array $payload): array
    {
        return [
            'runtime' => $this->positiveInt($payload['runtime'] ?? null),
            'directors' => $this->names($this->directors($payload), self::MAX_DIRECTORS),
            'countries' => $this->countryNames($payload['production_countries'] ?? []),
            'original_language' => $this->languageName($payload['original_language'] ?? null),
        ];
    }

    protected function people(array $payload): array
    {
        return [
            ...$this->peopleWithRole(ItemCredit::ROLE_DIRECTOR, $this->directors($payload)),
            ...$this->peopleWithRole(ItemCredit::ROLE_CAST, data_get($payload, 'credits.cast'), self::MAX_CAST),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    private function directors(array $payload): array
    {
        return collect(data_get($payload, 'credits.crew'))->where('job', 'Director')->values()->all();
    }
}
