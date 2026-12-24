<?php

namespace App\Http\Resources\Items;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Los grupos de ItemRelationsService, con el formato de los listados. */
class ItemRelationsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'set_in' => ItemListResource::collection($this->resource['set_in']),
            'based_on' => ItemListResource::collection($this->resource['based_on']),
            'inspired_by' => ItemListResource::collection($this->resource['inspired_by']),
            'adaptations' => ItemListResource::collection($this->resource['adaptations']),
            'saga' => ItemListResource::collection($this->resource['saga']),
            'set_here' => ItemListResource::collection($this->resource['set_here']),
        ];
    }
}
