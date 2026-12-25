<?php

namespace App\Http\Resources\Account;

use App\Http\Resources\Items\ItemListResource;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * La parte del ADN cultural (CulturalDnaService::forUser()) que se puede enseñar a otras personas: la del perfil público.
 * Lo que solo ve su dueño va en OwnCulturalDnaResource. Las notas y las medias van de 0 a 100.
 */
class CulturalDnaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            /** @var int */
            'rated' => $this->resource['rated'],
            /** @var int */
            'missing' => $this->resource['missing'],
            /** @var array<int, array{category: array{id: string, name: string, slug: string, icon: string|null}, titles: int, percentage: int}> */
            'categories' => $this->resource['categories']->map(fn (array $entry) => [
                'category' => $this->category($entry['category']),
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
                /** @var int */
                'rating' => $this->resource['contrarian']['rating'],
            ],
        ];
    }

    /** @return array{id: string, name: string, slug: string, icon: string|null} */
    protected function category(Category $category): array
    {
        return $category->only(['id', 'name', 'slug', 'icon']);
    }
}
