<?php

namespace App\Services\Items;

use App\Models\Category;
use App\Models\Item;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Valores por los que se puede filtrar el catálogo de una categoría, con el número de ítems visibles de cada uno.
 */
class CategoryFiltersService
{
    /**
     * Atributos filtrables de la categoría, en el orden del esquema. Solo se cachean los valores: las claves y las
     * etiquetas salen del esquema actual, así que un cambio en él no espera a que caduque la caché.
     *
     * @return array<int, array{key: string, label: string, values: array<int, array{value: string, items_count: int}>}>
     */
    public function forCategory(Category $category): array
    {
        $filters = [];

        foreach ($category->filterableAttributes() as $key => $attribute) {
            $filters[] = [
                'key' => $key,
                'label' => $attribute['label'],
                'values' => Cache::remember(
                    "categories:{$category->id}:filters:{$key}:{$attribute['type']}",
                    now()->addMinutes((int) config('discovery.filters.cache_minutes', 60)),
                    fn () => $this->values($category, $key, $attribute['type'])
                ),
            ];
        }

        return $filters;
    }

    /**
     * Valores del atributo de más a menos ítems visibles; a igualdad, por orden alfabético. Solo cuenta los que tienen
     * el tipo del esquema, que son los que encuentra el filtro del listado.
     *
     * @return array<int, array{value: string, items_count: int}>
     */
    private function values(Category $category, string $key, string $type): array
    {
        // Con un valor que no sea un array, jsonb_array_elements falla: el CASE lo deja sin elementos.
        $entries = $type === 'tags'
            ? "CASE WHEN jsonb_typeof(attributes->CAST(? AS text)) = 'array' THEN attributes->CAST(? AS text) ELSE '[]'::jsonb END"
            : 'jsonb_build_array(attributes->CAST(? AS text))';

        $items = Item::query()
            ->visible()
            ->where('category_id', $category->id)
            ->selectRaw("id, jsonb_array_elements({$entries}) AS entry", array_fill(0, substr_count($entries, '?'), $key));

        return DB::query()
            ->fromSub($items, 'entries')
            ->selectRaw("entry #>> '{}' AS value, count(DISTINCT id) AS items_count")
            ->whereRaw("jsonb_typeof(entry) = 'string'")
            ->groupBy('entry')
            ->orderByDesc('items_count')
            ->orderBy('value')
            ->limit((int) config('discovery.filters.max_values', 50))
            ->get()
            ->map(fn (object $row) => ['value' => $row->value, 'items_count' => (int) $row->items_count])
            ->all();
    }
}
