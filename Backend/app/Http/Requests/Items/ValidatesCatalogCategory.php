<?php

namespace App\Http\Requests\Items;

use App\Catalog\CatalogProviderRegistry;
use Illuminate\Validation\Rule;

/** Reglas y mensajes de la categoría, compartidos por la búsqueda y la importación bajo demanda. */
trait ValidatesCatalogCategory
{
    /**
     * Slugs de las categorías con proveedor que admiten la búsqueda y la importación bajo demanda (destinos no).
     *
     * @return list<string>
     */
    protected function catalogCategorySlugs(): array
    {
        $registry = app(CatalogProviderRegistry::class);

        return array_values(array_filter($registry->categorySlugs(), fn (string $slug) => $registry->supportsOnDemand($slug)));
    }

    /** La categoría existe, está activa y tiene proveedor. */
    protected function catalogCategoryRules(): array
    {
        return ['required', 'string', Rule::in($this->catalogCategorySlugs()), Rule::exists('categories', 'slug')->where('is_active', true)];
    }

    protected function catalogCategoryMessages(): array
    {
        return [
            'category.required' => 'Elige una categoría.',
            'category.in' => 'Esta categoría no admite añadir títulos desde el catálogo externo.',
            'category.exists' => 'Esta categoría no admite añadir títulos desde el catálogo externo.',
        ];
    }
}
