<?php

namespace App\Http\Resources\Items;

use App\Catalog\CatalogProviderRegistry;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Categoría. Anidada en un ítem puede llevar campos vacíos, si se cargó con columnas limitadas, y no lleva el recuento.
 *
 * @mixin Category
 */
class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'slug' => $this->slug,
            'image' => $this->image,
            /** @var int|null */
            'items_count' => $this->items_count,
            'attribute_schema' => $this->attribute_schema ?? [],
            'icon' => $this->icon,
            'sort_order' => $this->sort_order,
            // Si se pueden importar títulos bajo demanda.
            'has_catalog_provider' => app(CatalogProviderRegistry::class)->supportsOnDemand((string) $this->slug),
            // Los títulos que la representan. Solo en el listado de categorías.
            'covers' => ItemMinimalResource::collection($this->whenLoaded('covers')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
