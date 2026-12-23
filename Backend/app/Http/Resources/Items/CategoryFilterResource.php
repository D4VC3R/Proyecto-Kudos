<?php

namespace App\Http\Resources\Items;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Atributo por el que se puede filtrar una categoría, con sus valores y el número de ítems visibles de cada uno.
 * `key` y `value` se envían tal cual en GET /api/items como filters[key]=value.
 */
class CategoryFilterResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->resource['key'],
            'label' => $this->resource['label'],
            /** @var array<int, array{value: string, items_count: int}> */
            'values' => $this->resource['values'],
        ];
    }
}
