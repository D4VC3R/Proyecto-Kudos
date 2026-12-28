<?php

namespace App\Services\Social;

use App\Models\Category;
use App\Models\Item;
use App\Models\ItemComment;
use App\Models\User;
use App\Models\UserList;
use App\Models\Vote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Curiosidades de los usuarios: quién destaca en cada cosa. Solo cuentan las personas con el perfil público y sin
 * suspender, y solo con lo que han hecho en títulos que se pueden ver. A igualdad, la cuenta más antigua, como en el
 * ranking.
 *
 * Se cachean los IDs y no las personas: quien oculta su perfil deja de salir al momento.
 */
class UserCuriositiesService
{
    /**
     * Las que tienen datos suficientes, en el orden en el que se enseñan.
     *
     * @return Collection<int, array{key: string, value: int|float, unit: string, category: Category|null, user: User}>
     */
    public function all(): Collection
    {
        $rows = collect(Cache::remember(
            // Con el día: lo de este mes no puede seguir saliendo el siguiente.
            'curiosities:users:'.today()->toDateString(),
            now()->addMinutes(config('kudos.curiosities.cache_minutes')),
            fn () => $this->calculate(),
        ));

        $users = $this->people()->whereKey($rows->pluck('user_id'))->with(User::PUBLIC_CARD)->get(['id', 'username'])->keyBy('id');
        $categories = Category::query()->active()->get()->keyBy('id');

        return $rows
            ->filter(fn (array $row) => $users->has($row['user_id'])
                && ($row['category_id'] === null || $categories->has($row['category_id'])))
            ->map(fn (array $row) => [
                ...$row,
                'category' => $row['category_id'] === null ? null : $categories[$row['category_id']],
                'user' => $users[$row['user_id']],
            ])
            ->values();
    }

    /**
     * @return list<array{key: string, value: int|float, unit: string, category_id: string|null, user_id: string}>
     */
    private function calculate(): array
    {
        $byAverage = fn () => $this->ratings()
            ->groupBy('users.id')
            ->havingRaw('COUNT(*) >= ?', [config('kudos.curiosities.user_average_min_ratings')]);
        $highest = $this->first('highest_average', 'average', $byAverage(), 'AVG(votes.rating)');
        $lowest = $this->first('lowest_average', 'average', $byAverage(), 'AVG(votes.rating)', 'asc');

        $ratingsThisMonth = $this->ratings()
            ->where('votes.updated_at', '>=', now()->startOfMonth())
            ->whereRaw(Vote::BY_HAND_SQL)
            ->groupBy('users.id');
        $reviews = $this->people()
            ->joinSub(
                ItemComment::query()->whereNotNull('vote_id')->where('is_hidden', false)
                    ->whereIn('item_id', Item::query()->visible()->select('id'))->select('user_id'),
                'reviews', 'reviews.user_id', '=', 'users.id',
            )
            ->groupBy('users.id');
        $likedLists = $this->people()
            ->joinSub(
                UserList::query()->personal()->publiclyVisible()->where('likes_count', '>', 0)->select(['user_id', 'likes_count']),
                'liked_lists', 'liked_lists.user_id', '=', 'users.id',
            )
            ->groupBy('users.id');

        return array_values(array_filter([
            ...$this->mostRatingsByCategory(),
            $this->first('most_ratings_this_month', 'ratings', $ratingsThisMonth, 'COUNT(*)'),
            $highest,
            // Con una sola persona, o con todas empatadas, no hay quien ponga notas más bajas que otra.
            $lowest !== null && $lowest['user_id'] !== $highest['user_id'] ? $lowest : null,
            $this->first('most_reviews', 'reviews', $reviews, 'COUNT(*)'),
            $this->first('most_list_likes', 'likes', $likedLists, 'SUM(liked_lists.likes_count)'),
            $this->first('most_accepted_proposals', 'proposals', $this->people()->where('creations_accepted', '>', 0), 'creations_accepted'),
            // Un día suelto no es una racha.
            $this->first('longest_streak', 'days', $this->people()->where('max_login_streak_count', '>', 1), 'max_login_streak_count'),
        ]));
    }

    /** Quién ha valorado más títulos de cada categoría, en una sola consulta. */
    private function mostRatingsByCategory(): array
    {
        $ranked = $this->ratings()
            ->select(['items.category_id', 'users.id AS user_id'])
            ->selectRaw('COUNT(*) AS value')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY items.category_id ORDER BY COUNT(*) DESC, users.created_at, users.id) AS position')
            ->groupBy('items.category_id', 'users.id');

        return DB::query()
            ->fromSub($ranked, 'ranked')
            ->join('categories', 'categories.id', '=', 'ranked.category_id')
            ->where('ranked.position', 1)
            ->orderBy('categories.sort_order')
            ->orderBy('categories.name')
            ->get(['ranked.category_id', 'ranked.user_id', 'ranked.value'])
            ->map(fn (object $row) => $this->row('most_ratings_in_category', 'ratings', $row, $row->category_id))
            ->all();
    }

    /** La persona con el valor más alto (o más bajo) de `$valueSql`, o `null` si no hay ninguna. */
    private function first(string $key, string $unit, Builder $people, string $valueSql, string $direction = 'desc'): ?array
    {
        $row = $people
            ->select('users.id AS user_id')
            ->selectRaw("{$valueSql} AS value")
            ->orderBy('value', $direction)
            ->orderBy('users.created_at')
            ->orderBy('users.id')
            ->toBase()
            ->first();

        return $row === null ? null : $this->row($key, $unit, $row);
    }

    private function row(string $key, string $unit, object $row, ?string $categoryId = null): array
    {
        return [
            'key' => $key,
            'value' => $unit === 'average' ? round((float) $row->value, 1) : (int) $row->value,
            'unit' => $unit,
            'category_id' => $categoryId,
            'user_id' => $row->user_id,
        ];
    }

    private function people(): Builder
    {
        return User::query()->withPublicProfile()->notCurrentlyBanned();
    }

    /** Las personas unidas a sus votos con nota (`votes`) y a los títulos votados que se pueden ver (`items`). */
    private function ratings(): Builder
    {
        return $this->people()
            ->join('votes', 'votes.user_id', '=', 'users.id')
            ->joinSub(Item::query()->visible()->select(['id', 'category_id']), 'items', 'items.id', '=', 'votes.item_id')
            ->whereIn('votes.type', Vote::RATED_TYPES);
    }
}
