<?php

namespace App\Catalog\Providers;

use App\Models\ItemCredit;

/**
 * Proveedor de la categoría `series` con TMDB (external_id `tv:{id}`).
 */
final class TmdbTvProvider extends AbstractTmdbProvider
{
    public const CATEGORY_SLUG = 'series';

    protected const MEDIA_TYPE = 'tv';

    protected const TITLE_FIELD = 'name';

    protected const ORIGINAL_TITLE_FIELD = 'original_name';

    protected const RELEASE_DATE_FIELD = 'first_air_date';

    protected const DETAIL_APPENDS = 'external_ids,aggregate_credits,images,videos,watch/providers';

    protected const NEW_LISTS = ['tv/on_the_air', 'tv/popular'];

    /** Máximo de creadores y de cadenas (por coherencia con la dirección de las películas). */
    public const MAX_NAMES = 3;

    /** Estados de TMDB traducidos; un estado desconocido no se guarda (nunca en inglés). */
    public const STATUS_LABELS = [
        'Returning Series' => 'En emisión',
        'In Production' => 'En producción',
        'Planned' => 'Anunciada',
        'Pilot' => 'Piloto',
        'Ended' => 'Finalizada',
        'Canceled' => 'Cancelada',
        'Cancelled' => 'Cancelada',
    ];

    /** attribute_schema de `series` (lo siembra una migración en categories.attribute_schema). */
    public const ATTRIBUTE_SCHEMA = [
        ['key' => 'year', 'label' => 'Año', 'type' => 'integer', 'filterable' => true, 'show_in_card' => true],
        ['key' => 'genres', 'label' => 'Géneros', 'type' => 'tags', 'filterable' => true, 'show_in_card' => true],
        ['key' => 'seasons', 'label' => 'Temporadas', 'type' => 'integer', 'filterable' => false, 'show_in_card' => false],
        ['key' => 'episodes', 'label' => 'Episodios', 'type' => 'integer', 'filterable' => false, 'show_in_card' => false],
        ['key' => 'creators', 'label' => 'Creación', 'type' => 'tags', 'filterable' => false, 'show_in_card' => false],
        ['key' => 'networks', 'label' => 'Cadenas', 'type' => 'tags', 'filterable' => false, 'show_in_card' => false],
        ['key' => 'status', 'label' => 'Estado', 'type' => 'string', 'filterable' => false, 'show_in_card' => false],
    ];

    protected function detailAttributes(array $payload): array
    {
        return [
            'seasons' => $this->positiveInt($payload['number_of_seasons'] ?? null),
            'episodes' => $this->positiveInt($payload['number_of_episodes'] ?? null),
            'creators' => $this->names($payload['created_by'] ?? [], self::MAX_NAMES),
            'networks' => $this->names($payload['networks'] ?? [], self::MAX_NAMES),
            'status' => is_string($payload['status'] ?? null) ? (self::STATUS_LABELS[$payload['status']] ?? null) : null,
        ];
    }

    protected function people(array $payload): array
    {
        return [
            ...$this->peopleWithRole(ItemCredit::ROLE_CREATOR, $payload['created_by'] ?? []),
            // aggregate_credits y no credits, que solo trae el reparto de la última temporada.
            ...$this->peopleWithRole(ItemCredit::ROLE_CAST, data_get($payload, 'aggregate_credits.cast'), self::MAX_CAST),
        ];
    }
}
