<?php

namespace App\Http\Resources\Votes;

use App\Models\Vote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Vote */
class VoteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            /** @var float|null */
            'score' => $this->score,
            'rating' => $this->rating,
            'item_id' => $this->item_id,
            'voted_at' => $this->created_at?->toIso8601String(),
            'item' => $this->whenLoaded('item', fn () => [
                'id' => $this->item->id,
                'name' => $this->item->name,
                'images' => $this->item->images,
                'category_id' => $this->item->category_id,
                'released_at' => $this->item->released_at?->toDateString(),
                'category' => $this->when($this->item->relationLoaded('category'), fn () => [
                    'id' => $this->item->category?->id,
                    'name' => $this->item->category?->name,
                    'slug' => $this->item->category?->slug,
                ]),
            ]),
        ];
    }
}
