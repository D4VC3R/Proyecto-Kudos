<?php

namespace App\Http\Resources\Items;

use App\Models\ItemCredit;
use App\Models\Person;
use App\Services\Items\ItemAttribution;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ficha de una persona, con sus títulos del catálogo por papel.
 *
 * @mixin Person
 */
class PersonProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'photo' => $this->photo(),
            'birthday' => $this->birthday?->toDateString(),
            'deathday' => $this->deathday?->toDateString(),
            'place_of_birth' => $this->place_of_birth,
            'biography' => $this->biography,
            'attribution' => [
                'data_source' => ItemAttribution::personSource($this->resource),
                'biography_source' => ItemAttribution::textSource($this->biography, $this->biography_source, $this->biography_url),
            ],
            'filmography' => [
                'director' => $this->itemsWithRole(ItemCredit::ROLE_DIRECTOR),
                'creator' => $this->itemsWithRole(ItemCredit::ROLE_CREATOR),
                'cast' => $this->itemsWithRole(ItemCredit::ROLE_CAST),
            ],
        ];
    }

    /** Del más reciente al más antiguo, sin los ocultos (que llegan sin cargar). */
    private function itemsWithRole(string $role): AnonymousResourceCollection
    {
        return ItemListResource::collection(
            $this->credits->where('role', $role)->pluck('item')->filter()->sortBy([['released_at', 'desc'], ['name', 'asc']])->values(),
        );
    }
}
