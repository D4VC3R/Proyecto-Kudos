<?php

namespace App\Services\Items;

use App\Models\Category;
use App\Models\Item;
use App\Models\ItemComment;
use App\Models\ListItem;
use App\Models\UserList;
use App\Models\Vote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Curiosidades de una categoría: qué título destaca en cada cosa. Son recuentos y medias de toda la comunidad, sin
 * nombres. A igualdad, el título mejor situado en el ranking (`bayes_score`) y, después, el `id`.
 *
 * Se cachean los IDs y no los títulos: uno que se desactiva deja de salir al momento.
 */
class CategoryCuriositiesService
{
    /**
     * Las que tienen datos suficientes, en el orden en el que se enseñan.
     *
     * @return Collection<int, array{key: string, value: int|float, unit: string, category: Category, item: Item}>
     */
    public function forCategory(Category $category): Collection
    {
        $rows = collect(Cache::remember(
            // Con el día: lo de hoy no puede seguir saliendo mañana.
            "curiosities:category:{$category->id}:".today()->toDateString(),
            now()->addMinutes(config('kudos.curiosities.cache_minutes')),
            fn () => $this->calculate($category),
        ));

        $items = $category->items()->active()->whereKey($rows->pluck('item_id'))->get()->keyBy('id');

        return $rows
            ->filter(fn (array $row) => $items->has($row['item_id']))
            ->map(fn (array $row) => [...$row, 'category' => $category, 'item' => $items[$row['item_id']]])
            ->values();
    }

    /**
     * @return list<array{key: string, value: int|float, unit: string, item_id: string}>
     */
    private function calculate(Category $category): array
    {
        $items = fn () => $category->items()->active()->getQuery();
        $ratings = fn () => $items()
            ->join('votes', 'votes.item_id', '=', 'items.id')
            ->whereIn('votes.type', Vote::RATED_TYPES)
            ->groupBy('items.id');
        $ratingsSince = fn ($date) => $ratings()->where('votes.updated_at', '>=', $date)->whereRaw(Vote::BY_HAND_SQL);

        $byMonthAverage = fn () => $ratingsSince(now()->startOfMonth())
            ->havingRaw('COUNT(*) >= ?', [config('kudos.curiosities.month_average_min_votes')]);
        $best = $this->first('best_rated_this_month', 'average', $byMonthAverage(), 'AVG(votes.rating)');
        $worst = $this->first('worst_rated_this_month', 'average', $byMonthAverage(), 'AVG(votes.rating)', 'asc');

        $inLists = $items()
            ->joinSub(
                ListItem::query()->whereIn('list_id', UserList::query()->publiclyVisible()->select('id'))->select('item_id'),
                'entries', 'entries.item_id', '=', 'items.id',
            )
            ->groupBy('items.id');
        $divisive = $ratings()->havingRaw(
            'COUNT(*) >= ? AND STDDEV_POP(votes.rating) > 0',
            [config('kudos.curiosities.divisive_min_votes')],
        );
        $commented = $items()
            ->joinSub(
                ItemComment::query()->where('is_hidden', false)->select('item_id'),
                'comments', 'comments.item_id', '=', 'items.id',
            )
            ->groupBy('items.id');

        return array_values(array_filter([
            $this->first('most_votes', 'ratings', $items()->where('vote_count', '>', 0), 'vote_count'),
            $this->first('most_votes_today', 'ratings', $ratingsSince(today()), 'COUNT(*)'),
            $best,
            // Con un solo título, o con todos empatados, no hay uno peor que otro.
            $worst !== null && $worst['item_id'] !== $best['item_id'] ? $worst : null,
            $this->first('in_most_lists', 'lists', $inLists, 'COUNT(*)'),
            $this->first('most_divisive', 'deviation', $divisive, 'STDDEV_POP(votes.rating)'),
            $this->first('most_commented', 'comments', $commented, 'COUNT(*)'),
        ]));
    }

    /** El título con el valor más alto (o más bajo) de `$valueSql`, o `null` si no hay ninguno. */
    private function first(string $key, string $unit, Builder $items, string $valueSql, string $direction = 'desc'): ?array
    {
        $row = $items
            ->select('items.id AS item_id')
            ->selectRaw("{$valueSql} AS value")
            ->orderBy('value', $direction)
            ->orderByDesc('items.bayes_score')
            ->orderBy('items.id')
            ->toBase()
            ->first();

        return $row === null ? null : [
            'key' => $key,
            'value' => in_array($unit, ['average', 'deviation'], true) ? round((float) $row->value, 1) : (int) $row->value,
            'unit' => $unit,
            'item_id' => $row->item_id,
        ];
    }
}
