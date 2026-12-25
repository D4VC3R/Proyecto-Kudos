<?php

namespace App\Services\Account;

use App\Catalog\Providers\TmdbMovieProvider;
use App\Catalog\Providers\TmdbTvProvider;
use App\Models\Category;
use App\Models\Item;
use App\Models\Proposal;
use App\Models\User;
use App\Models\Vote;
use App\Services\Items\ItemStatsService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Estadísticas de una persona, solo para ella. Los totales cuentan todos sus votos; las notas, la actividad, el tiempo,
 * los mejores y los récords, solo los títulos que se pueden ver.
 *
 * Los votos se agrupan en la base de datos: el número de consultas no depende de cuántos haya.
 */
class UserStatisticsService
{
    /** Tamaño de «los 100 mejores» de cada categoría. */
    private const TOP_SIZE = 100;

    private const RUNTIME_SQL = "(items.attributes->>'runtime')::int";

    private const EPISODES_SQL = "(items.attributes->>'episodes')::int";

    /**
     * @return array<string, mixed>
     */
    public function forUser(User $user): array
    {
        // Un solo recorrido de los votos del usuario; las propuestas aceptadas y los comentarios van como subconsultas.
        $counts = DB::selectOne(
            'SELECT COUNT(*) FILTER (WHERE type = ?) AS total_votes,
                    COUNT(*) FILTER (WHERE type = ?) AS total_want,
                    COUNT(*) FILTER (WHERE type = ?) AS total_not_interested,
                    AVG(rating) FILTER (WHERE type = ?) AS average_rating,
                    (SELECT COUNT(*) FROM proposals WHERE creator_id = ? AND status = ? AND deleted_at IS NULL) AS accepted_proposals,
                    (SELECT COUNT(*) FROM item_comments WHERE user_id = ? AND deleted_at IS NULL) AS total_comments
             FROM votes WHERE user_id = ?',
            [
                Vote::TYPE_VOTE,
                Vote::TYPE_WANT,
                Vote::TYPE_NOT_INTERESTED,
                Vote::TYPE_VOTE,
                $user->id,
                Proposal::STATUS_ACCEPTED,
                $user->id,
                $user->id,
            ]
        );

        $favoriteCategory = DB::table('votes')
            ->join('items', 'votes.item_id', '=', 'items.id')
            ->join('categories', 'items.category_id', '=', 'categories.id')
            ->where('votes.user_id', $user->id)
            ->where('votes.type', Vote::TYPE_VOTE)
            ->groupBy('categories.id', 'categories.name')
            ->orderByRaw('COUNT(*) DESC')
            ->value('categories.name');

        $categories = Category::query()->listed()->get();
        $rated = $this->ratedByCategory($user);
        $top = $this->topRatedByCategory($user);
        $months = $this->ratedByMonth($user);

        $totalNotInterested = (int) $counts->total_not_interested;

        return [
            'total_votes' => (int) $counts->total_votes,
            'total_skips' => $totalNotInterested, // alias heredado de total_not_interested (R7)
            'total_want' => (int) $counts->total_want,
            'total_not_interested' => $totalNotInterested,
            'average_rating' => $counts->average_rating === null ? null : round((float) $counts->average_rating, 1),
            'favorite_category' => $favoriteCategory,
            'accepted_proposals' => (int) $counts->accepted_proposals,
            'total_comments' => (int) $counts->total_comments,
            'current_login_streak' => $user->login_streak_count,
            'max_login_streak' => $user->max_login_streak_count,
            'total_kudos' => $user->total_kudos,
            'ratings' => $this->ratings($rated),
            'by_category' => $categories->map(fn (Category $category) => [
                'category' => $category,
                'ratings' => $this->ratings($rated->where('category_id', $category->id)),
                'top_100' => ['rated' => $top[$category->id]->rated ?? 0, 'total' => $top[$category->id]->total ?? 0],
            ]),
            'monthly_activity' => $this->monthlyActivity($months),
            'time_spent' => $this->timeSpent($rated, $categories->pluck('id', 'slug')),
            'records' => [...$this->itemRecords($user), 'busiest_month' => $this->busiestMonth($months)],
        ];
    }

    /**
     * Votos de cada nota por categoría, con las duraciones y los episodios de sus títulos.
     *
     * @return Collection<int, object{category_id: string, rating: int, votes: int, minutes: int|null, with_minutes: int, episodes: int|null, with_episodes: int}>
     */
    private function ratedByCategory(User $user): Collection
    {
        return Item::query()
            ->ratedBy($user)
            ->toBase()
            ->groupBy('items.category_id', 'votes.rating')
            ->select('items.category_id', 'votes.rating')
            ->selectRaw('COUNT(*) AS votes')
            ->selectRaw('SUM('.self::RUNTIME_SQL.') AS minutes, COUNT('.self::RUNTIME_SQL.') AS with_minutes')
            ->selectRaw('SUM('.self::EPISODES_SQL.') AS episodes, COUNT('.self::EPISODES_SQL.') AS with_episodes')
            ->get();
    }

    /**
     * Cuántos de los mejores de cada categoría ha valorado, en el orden de «Mejor valorados». Los títulos sin votos no
     * cuentan, así que `total` baja de 100 en una categoría con pocos valorados.
     *
     * @return Collection<string, object{id: string, total: int, rated: int}>
     */
    private function topRatedByCategory(User $user): Collection
    {
        $best = Item::query()
            ->select('items.id')
            ->active()
            ->whereColumn('items.category_id', 'categories.id')
            ->where('vote_count', '>', 0)
            ->applySorting()
            ->limit(self::TOP_SIZE);

        return Category::query()
            ->active()
            ->joinLateral($best, 'best')
            ->leftJoin('votes', fn ($join) => $join->on('votes.item_id', '=', 'best.id')
                ->where('votes.user_id', $user->id)
                ->whereIn('votes.type', Vote::RATED_TYPES))
            ->toBase()
            ->groupBy('categories.id')
            ->select('categories.id')
            ->selectRaw('COUNT(*) AS total, COUNT(votes.id) AS rated')
            ->get()
            ->keyBy('id');
    }

    /**
     * Títulos valorados en cada mes (UTC), a mano e importados, desde el primero. La fecha es la del último cambio del
     * voto: un título que pasa de la wishlist a valorado conserva su created_at.
     *
     * @return Collection<string, object{month: string, rated: int, imported: int}>
     */
    private function ratedByMonth(User $user): Collection
    {
        return Item::query()
            ->ratedBy($user)
            ->toBase()
            ->groupBy('month')
            ->selectRaw("to_char(votes.updated_at, 'YYYY-MM') AS month")
            ->selectRaw('COUNT(*) FILTER (WHERE '.Vote::BY_HAND_SQL.') AS rated')
            ->selectRaw('COUNT(*) FILTER (WHERE NOT '.Vote::BY_HAND_SQL.') AS imported')
            ->get()
            ->keyBy('month');
    }

    /**
     * @param  Collection<int, object{rating: int, votes: int}>  $rows
     * @return array{titles: int, average: float|null, distribution: list<array{min: int, max: int, count: int}>}
     */
    private function ratings(Collection $rows): array
    {
        $titles = $rows->sum('votes');

        return [
            'titles' => $titles,
            'average' => $titles === 0 ? null : round($rows->sum(fn (object $row) => $row->rating * $row->votes) / $titles, 1),
            'distribution' => ItemStatsService::distribution($rows),
        ];
    }

    /**
     * Los últimos 12 meses, con el actual al final.
     *
     * @return list<array{month: string, rated: int, imported: int}>
     */
    private function monthlyActivity(Collection $months): array
    {
        return array_map(function (int $ago) use ($months) {
            $month = now()->startOfMonth()->subMonths($ago)->format('Y-m');

            return ['month' => $month, 'rated' => $months[$month]->rated ?? 0, 'imported' => $months[$month]->imported ?? 0];
        }, range(11, 0));
    }

    /**
     * El mes con más títulos valorados a mano; si hay empate, el más reciente. Los importados no cuentan: ganaría siempre
     * el mes de la importación.
     *
     * @return array{month: string, titles: int}|null
     */
    private function busiestMonth(Collection $months): ?array
    {
        $busiest = $months->where('rated', '>', 0)->sortBy([['rated', 'desc'], ['month', 'desc']])->first();

        return $busiest === null ? null : ['month' => $busiest->month, 'titles' => $busiest->rated];
    }

    /**
     * @param  Collection<string, string>  $categoryIds  El id de cada categoría activa, por su slug.
     * @return array{movies: array{hours: float, titles: int, without_data: int}, series: array{episodes: int, titles: int, without_data: int}}
     */
    private function timeSpent(Collection $rated, Collection $categoryIds): array
    {
        $movies = $rated->where('category_id', $categoryIds->get(TmdbMovieProvider::CATEGORY_SLUG));
        $series = $rated->where('category_id', $categoryIds->get(TmdbTvProvider::CATEGORY_SLUG));

        return [
            'movies' => [
                'hours' => round($movies->sum('minutes') / 60, 1),
                'titles' => $movies->sum('votes'),
                'without_data' => $movies->sum('votes') - $movies->sum('with_minutes'),
            ],
            'series' => [
                'episodes' => $series->sum('episodes'),
                'titles' => $series->sum('votes'),
                'without_data' => $series->sum('votes') - $series->sum('with_episodes'),
            ],
        ];
    }

    /**
     * Títulos récord, con la nota de la persona en `user_rating` y la duración en `minutes`.
     *
     * @return array{oldest: Item|null, longest_movie: Item|null, contrarian: Item|null}
     */
    private function itemRecords(User $user): array
    {
        $rated = Item::query()
            ->ratedBy($user)
            ->select('items.*', 'votes.rating as user_rating')
            ->selectRaw(self::RUNTIME_SQL.' AS minutes');

        $records = [
            'oldest' => $rated->clone()->whereNotNull('released_at')->orderBy('released_at')->orderBy('items.id')->first(),
            'longest_movie' => $rated->clone()
                ->whereRelation('category', 'slug', TmdbMovieProvider::CATEGORY_SLUG)
                ->whereRaw(self::RUNTIME_SQL.' IS NOT NULL')
                ->orderByDesc('minutes')
                ->orderBy('items.id')
                ->first(),
            // Con el mismo criterio que el título a contracorriente del ADN.
            'contrarian' => $rated->clone()
                ->where('vote_count', '>=', config('dna.community_min_votes'))
                ->whereColumn('votes.rating', '!=', 'items.vote_avg')
                ->orderByRaw('ABS(votes.rating - items.vote_avg) DESC')
                ->orderBy('items.id')
                ->first(),
        ];

        EloquentCollection::make(array_filter($records))
            ->load(['category', 'userVote' => fn ($vote) => $vote->where('user_id', $user->id)]);

        return $records;
    }
}
