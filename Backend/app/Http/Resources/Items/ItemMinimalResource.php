<?php

namespace App\Http\Resources\Items;

use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ítem en un ranking: solo lo que pinta el pódium.
 */
class ItemMinimalResource extends JsonResource
{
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
            'vote_avg' => (float) $item->vote_avg,
            /** @var float|null */
            'rating_avg' => $item->rating_avg,
            'vote_count' => (int) $item->vote_count,
        ];
    }
}
