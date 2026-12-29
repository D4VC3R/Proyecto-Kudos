<?php

namespace App\Services\Items;

use App\Catalog\Support\Country;
use App\Models\Item;

/**
 * Destinos visibles que son los países de producción de un ítem (attributes.countries, según TMDB). No dice dónde
 * transcurre la historia: eso es ItemRelation::TYPE_SET_IN, que sale de Wikidata.
 */
class ProductionPlacesService
{
    /**
     * Se buscan por QID y no por nombre: el destino puede llamarse de otra forma («República Popular China») y hay
     * ciudades y regiones homónimas.
     *
     * @return list<array{country: string, id: string, category: array{slug: string}}>
     */
    public function for(Item $item): array
    {
        $names = $item->getAttribute('attributes')['countries'] ?? [];

        if ($names === []) {
            return [];
        }

        $qids = array_intersect_key(Country::qidsByName(), array_flip($names));

        if ($qids === []) {
            return [];
        }

        $countries = array_flip($qids);

        return Item::query()->visible()->whereIn('wikidata_id', $qids)->with('category:id,slug')->get(['id', 'wikidata_id', 'category_id'])
            ->map(fn (Item $place) => [
                'country' => $countries[$place->wikidata_id],
                'id' => $place->id,
                'category' => ['slug' => $place->category->slug],
            ])->all();
    }
}
