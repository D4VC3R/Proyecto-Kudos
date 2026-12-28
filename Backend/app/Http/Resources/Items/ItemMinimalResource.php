<?php

namespace App\Http\Resources\Items;

use App\Http\Resources\Items\Concerns\FormatsImages;
use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ítem en un ranking o en las portadas de una categoría: solo lo que pintan.
 */
class ItemMinimalResource extends JsonResource
{
    use FormatsImages;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Item $item */
        $item = $this->resource;

        return [
            'id' => $item->id,
            'name' => $item->name,
            'images' => collect($item->images ?? [])
                ->take(1)
                ->map(fn ($image) => $this->imageFields($image))
                ->toArray(),
            /** @var float|null */
            'rating_avg' => $item->rating_avg,
            'vote_count' => (int) $item->vote_count,
        ];
    }
}
