<?php

namespace App\Http\Resources\Account;

use App\Http\Resources\Items\ItemListResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * ADN cultural de un usuario: el resultado de CulturalDnaService::forUser(), en GET /api/profile/dna y en el perfil
 * público. Las notas y las medias van de 0 a 100.
 */
class CulturalDnaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'rated' => $this->resource['rated'],
            'missing' => $this->resource['missing'],
            'categories' => $this->resource['categories']->map(fn (array $entry) => [
                'category' => [
                    'id' => $entry['category']->id,
                    'name' => $entry['category']->name,
                    'slug' => $entry['category']->slug,
                    'icon' => $entry['category']->icon,
                ],
                'titles' => $entry['titles'],
                'percentage' => $entry['percentage'],
            ])->all(),
            /** @var array<int, array{name: string, titles: int, average: float}> */
            'genres' => $this->resource['genres'],
            /** @var array{year: int, titles: int, average: float}|null */
            'decade' => $this->resource['decade'],
            /** @var array{average: float, community_average: float, titles: int, verdict: 'stricter'|'more_generous'|'similar'}|null */
            'community' => $this->resource['community'],
            'contrarian' => $this->resource['contrarian'] === null ? null : [
                'item' => new ItemListResource($this->resource['contrarian']['item']),
                'rating' => $this->resource['contrarian']['rating'],
            ],
        ];
    }
}
