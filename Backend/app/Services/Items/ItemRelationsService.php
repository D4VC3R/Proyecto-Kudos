<?php

namespace App\Services\Items;

use App\Models\Item;
use App\Models\ItemRelation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Ítems visibles del catálogo relacionados con otro según Wikidata (ItemRelation), por grupos. */
class ItemRelationsService
{
    /**
     * Hasta discovery.relations.limit ítems por grupo, con la categoría y, si hay sesión, el voto de quien mira. La saga
     * va por orden de estreno, y los demás grupos, de más a menos valorado.
     *
     * @return array<string, Collection<int, Item>>
     */
    public function for(Item $item, ?User $viewer): array
    {
        // La mayoría de los ítems no tiene ninguna: con estas dos consultas basta para no buscar en los grupos vacíos.
        $targetIds = ItemRelation::query()->where('item_id', $item->id)->get()
            ->mapToGroups(fn (ItemRelation $relation) => [$relation->type => $relation->target_wikidata_id]);
        $sourceTypes = ItemRelation::query()->where('target_wikidata_id', $item->wikidata_id)->distinct()->pluck('type');

        $targets = fn (string $type) => $targetIds->has($type)
            ? Item::query()->whereIn('wikidata_id', $targetIds[$type])
            : null;
        $sources = fn (string ...$types) => $sourceTypes->intersect($types)->isNotEmpty()
            ? $this->sources($types, [$item->wikidata_id])
            : null;

        $groups = [
            'set_in' => $targets(ItemRelation::TYPE_SET_IN),
            'based_on' => $targets(ItemRelation::TYPE_BASED_ON),
            'inspired_by' => $targets(ItemRelation::TYPE_INSPIRED_BY),
            'adaptations' => $sources(ItemRelation::TYPE_BASED_ON, ItemRelation::TYPE_INSPIRED_BY),
            'saga' => $targetIds->has(ItemRelation::TYPE_SAGA)
                ? $this->sources([ItemRelation::TYPE_SAGA], $targetIds[ItemRelation::TYPE_SAGA])->orderBy('released_at')
                : null,
            'set_here' => $sources(ItemRelation::TYPE_SET_IN),
        ];

        $groups = array_map(fn (?Builder $query) => $query
            ?->visible()
            ->whereKeyNot($item->id)
            ->orderByDesc('bayes_score')
            ->orderByDesc('popularity')
            ->orderBy('id')
            ->limit(config('discovery.relations.limit'))
            ->get() ?? new Collection, $groups);

        // De una vez para todos los grupos, y no una consulta por cada uno.
        $all = new Collection(array_merge(...array_map(fn (Collection $items) => $items->all(), array_values($groups))));
        $all->load(['category', ...($viewer ? ['userVote' => fn ($vote) => $vote->where('user_id', $viewer->id)] : [])]);

        return $groups;
    }

    /**
     * Los ítems que apuntan con esos tipos a alguna de esas entidades.
     *
     * @param  list<string>  $types
     * @param  iterable<string>  $targetIds
     */
    private function sources(array $types, iterable $targetIds): Builder
    {
        return Item::query()->whereIn('id', ItemRelation::query()
            ->whereIn('type', $types)
            ->whereIn('target_wikidata_id', $targetIds)
            ->select('item_id'));
    }
}
