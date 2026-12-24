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
        $groups = [
            'set_in' => $this->targets($item, ItemRelation::TYPE_SET_IN),
            'based_on' => $this->targets($item, ItemRelation::TYPE_BASED_ON),
            'inspired_by' => $this->targets($item, ItemRelation::TYPE_INSPIRED_BY),
            'adaptations' => $this->sources($item, ItemRelation::TYPE_BASED_ON, ItemRelation::TYPE_INSPIRED_BY),
            'saga' => $this->saga($item),
            'set_here' => $this->sources($item, ItemRelation::TYPE_SET_IN),
        ];

        $groups = array_map(fn (Builder $query) => $query
            ->visible()
            ->whereKeyNot($item->id)
            ->orderByDesc('bayes_score')
            ->orderByDesc('popularity')
            ->orderBy('id')
            ->limit(config('discovery.relations.limit'))
            ->get(), $groups);

        // De una vez para todos los grupos, y no una consulta por cada uno.
        $all = new Collection(array_merge(...array_map(fn (Collection $items) => $items->all(), array_values($groups))));
        $all->load(['category', ...($viewer ? ['userVote' => fn ($vote) => $vote->where('user_id', $viewer->id)] : [])]);

        return $groups;
    }

    /** Los ítems a los que apunta este. */
    private function targets(Item $item, string $type): Builder
    {
        return Item::query()->whereIn('wikidata_id', $this->targetIds($item, $type));
    }

    /** Los ítems que apuntan a este. */
    private function sources(Item $item, string ...$types): Builder
    {
        return Item::query()->whereIn('id', ItemRelation::query()
            ->whereIn('type', $types)
            ->where('target_wikidata_id', $item->wikidata_id)
            ->select('item_id'));
    }

    private function saga(Item $item): Builder
    {
        return Item::query()
            ->whereIn('id', ItemRelation::query()
                ->where('type', ItemRelation::TYPE_SAGA)
                ->whereIn('target_wikidata_id', $this->targetIds($item, ItemRelation::TYPE_SAGA))
                ->select('item_id'))
            ->orderBy('released_at');
    }

    private function targetIds(Item $item, string $type): Builder
    {
        return ItemRelation::query()->where('item_id', $item->id)->where('type', $type)->select('target_wikidata_id');
    }
}
