<?php

namespace App\Catalog\Providers;

use App\Catalog\CatalogItemData;

/**
 * Fuente externa de una categoría del catálogo (TMDB, Wikidata…). Solo se usa desde jobs y comandos,
 * nunca al servir una página (fuentes-externas §1.2).
 */
interface CatalogProvider
{
    /** Clave tal como se guarda en item_sources.provider (p. ej. 'tmdb'). */
    public function key(): string;

    /**
     * true si el external_id es suyo, sin hacer peticiones. Películas y series comparten la clave 'tmdb' y se
     * distinguen así ('movie:603' y 'tv:1399').
     */
    public function recognizes(string $externalId): bool;

    /**
     * Candidatos para la importación bajo demanda (~10 como máximo; pueden ser parciales).
     *
     * @return list<CatalogItemData>
     */
    public function search(string $query): array;

    /** Ficha completa en español. null si la fuente devuelve 404. */
    public function fetch(string $externalId): ?CatalogItemData;

    /**
     * external_id de las novedades y los populares, sin repetir, para la importación periódica. Conviene un generador:
     * quien lo recorre deja de pedir páginas al parar.
     *
     * @return iterable<string>
     */
    public function fetchNew(): iterable;
}
