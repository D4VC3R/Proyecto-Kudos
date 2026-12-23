<?php

namespace App\Http\Resources\Items;

use App\Http\Resources\Social\ChatPartnerResource;
use App\Models\Vote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lo que opinan los tuyos de un título (CircleRatingsService). La media de las personas afines es anónima: ni quiénes ni
 * cuántas son.
 */
class CircleRatingsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** @var int|null */
            'affinity_rating' => $this->resource['affinity_rating'],
            'connections' => $this->resource['connections']->map(fn (Vote $vote) => [
                'person' => new ChatPartnerResource($vote->user),
                'rating' => $vote->rating,
            ]),
        ];
    }
}
