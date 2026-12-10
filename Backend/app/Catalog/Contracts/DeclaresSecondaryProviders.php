<?php

namespace App\Catalog\Contracts;

/**
 * Proveedor que añade a sus fichas fuentes secundarias de otros servicios (IGDB, la página de Steam). Las que
 * declara son suyas: si una ficha deja de traer una, el importador la borra en vez de dejarla huérfana.
 */
interface DeclaresSecondaryProviders
{
    /** @return list<string> valores de item_sources.provider */
    public function secondaryProviders(): array;
}
