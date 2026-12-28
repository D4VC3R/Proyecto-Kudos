<?php

namespace App\Http\Resources\Items;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Curiosidad de una categoría (CategoryCuriositiesService::forCategory()).
 */
class CategoryCuriosityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            /** @var string */
            'key' => $this->resource['key'],
            /** @var int|float */
            'value' => $this->resource['value'],
            /** @var string */
            'unit' => $this->resource['unit'],
            /** @var array{id: string, name: string, slug: string, icon: string|null} */
            'category' => $this->resource['category']->only(['id', 'name', 'slug', 'icon']),
            'item' => new ItemMinimalResource($this->resource['item']),
        ];
    }
}
