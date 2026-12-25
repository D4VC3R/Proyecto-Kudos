<?php

namespace App\Http\Resources\Account;

use App\Http\Resources\Items\ItemListResource;
use Illuminate\Http\Request;

/**
 * El ADN cultural completo, solo para su dueño (GET /api/profile/dna).
 */
class OwnCulturalDnaResource extends CulturalDnaResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            /** @var array{key: string, name: string, phrase: string}|null */
            'archetype' => $this->resource['archetype'],
            /** @var array<int, array{name: string, titles: int, average: float}> */
            'least_liked_genres' => $this->resource['least_liked_genres'],
            /** @var array{niche_percentage: int, titles: int, verdict: 'mainstream'|'balanced'|'niche'}|null */
            'popularity' => $this->resource['popularity'],
            'hidden_gem' => $this->resource['hidden_gem'] === null ? null : [
                'item' => new ItemListResource($this->resource['hidden_gem']['item']),
                /** @var int */
                'rating' => $this->resource['hidden_gem']['rating'],
            ],
            // Las claves de `favorites` dependen de la categoría.
            /** @var array<int, array{category: array{id: string, name: string, slug: string, icon: string|null}, rated: int, missing: int, decade: array{year: int, titles: int, average: float}|null, favorites: array<string, array<int, array{name: string, titles: int, average: float}>>}> */
            'by_category' => $this->resource['by_category']->map(fn (array $entry) => [
                'category' => $this->category($entry['category']),
                'rated' => $entry['rated'],
                'missing' => $entry['missing'],
                'decade' => $entry['decade'],
                'favorites' => $entry['favorites'],
            ])->all(),
        ];
    }
}
