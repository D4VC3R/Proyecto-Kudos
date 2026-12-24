<?php

namespace App\Catalog\Providers;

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

    protected const DETAIL_APPENDS = 'external_ids,credits,images,videos';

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
        $crew = data_get($payload, 'credits.crew');
        $directors = [];

        foreach (is_array($crew) ? $crew : [] as $member) {
            if (is_array($member) && ($member['job'] ?? null) === 'Director') {
                $directors[] = $member;
            }
        }

        return [
            'runtime' => $this->positiveInt($payload['runtime'] ?? null),
            'directors' => $this->names($directors, self::MAX_DIRECTORS),
            'countries' => $this->countryNames($payload['production_countries'] ?? []),
            'original_language' => $this->languageName($payload['original_language'] ?? null),
        ];
    }
}
