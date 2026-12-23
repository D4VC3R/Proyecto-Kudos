<?php

namespace App\Services\Social;

use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Afinidad entre dos personas a partir de lo que han valorado las dos (docs/adr/0009-afinidad.md).
 * Los parámetros están en config/affinity.php.
 */
class AffinityService
{
    /** Los votos que cuentan para la afinidad: notas y wishlist. */
    public const VOTE_TYPES = [Vote::TYPE_VOTE, Vote::TYPE_WANT];

    // La nota sale de votes.score, el dato de referencia mientras exista
    private const RATING_A = 'CAST(vote_a.score * 10 AS integer)';

    private const RATING_B = 'CAST(vote_b.score * 10 AS integer)';

    /**
     * Compara a dos usuarios con una sola consulta. Es simétrico: al cambiar el orden solo se intercambian rating_a y
     * rating_b. `percentage` es null si no llegan al mínimo de títulos en común, y `missing`, los que faltan.
     * `categories` va por ID de categoría y solo trae las que tienen algún título valorado por los dos.
     * Las coincidencias salen de la suma de notas más alta a la más baja y los desacuerdos, de más a menos diferencia.
     *
     * @return array{
     *     percentage: int|null,
     *     common: int,
     *     missing: int,
     *     categories: array<string, array{percentage: int|null, common: int, missing: int}>,
     *     matches: list<array{item_id: string, rating_a: int, rating_b: int}>,
     *     disagreements: list<array{item_id: string, rating_a: int, rating_b: int}>
     * }
     */
    public function between(User $a, User $b): array
    {
        // El orden por ID hace que los empates salgan igual en los dos sentidos
        [$rated, $wanted] = $this->sharedVotes($a)
            ->where('vote_b.user_id', $b->id)
            ->orderBy('items.id')
            ->selectRaw('items.id AS item_id, items.category_id, vote_a.type')
            ->selectRaw(self::RATING_A.' AS rating_a, '.self::RATING_B.' AS rating_b')
            ->get()
            ->partition('type', Vote::TYPE_VOTE);

        return [
            ...$this->affinity($this->sums($rated), $wanted->count()),
            'categories' => $rated->groupBy('category_id')->map(fn (Collection $votes) => $this->affinity($this->sums($votes)))->all(),
            'matches' => $this->ratings(
                $rated->filter(fn (object $vote) => min($vote->rating_a, $vote->rating_b) >= config('affinity.matches.min_rating'))
                    ->sortByDesc(fn (object $vote) => $vote->rating_a + $vote->rating_b)
                    ->take(config('affinity.matches.limit'))
            ),
            'disagreements' => $this->ratings(
                $rated->filter(fn (object $vote) => abs($vote->rating_a - $vote->rating_b) >= config('affinity.disagreements.min_difference'))
                    ->sortByDesc(fn (object $vote) => abs($vote->rating_a - $vote->rating_b))
                    ->take(config('affinity.disagreements.limit'))
            ),
        ];
    }

    /**
     * El total y las categorías de between() con varias personas a la vez, en una consulta. No sale quien no comparte nada.
     *
     * @param  list<string>  $userIds
     * @return array<string, array{
     *     percentage: int|null,
     *     common: int,
     *     missing: int,
     *     categories: array<string, array{percentage: int|null, common: int, missing: int}>
     * }>
     */
    public function withMany(User $user, array $userIds): array
    {
        $a = '('.self::RATING_A.' - ?::int)';
        $b = '('.self::RATING_B.' - ?::int)';
        $center = config('affinity.center');

        return $this->sharedVotes($user)
            ->whereIn('vote_b.user_id', $userIds)
            ->groupBy('vote_b.user_id', 'items.category_id')
            ->selectRaw('vote_b.user_id, items.category_id')
            ->selectRaw('COUNT(*) FILTER (WHERE vote_a.type = ?) AS common', [Vote::TYPE_VOTE])
            ->selectRaw('COUNT(*) FILTER (WHERE vote_a.type = ?) AS wanted', [Vote::TYPE_WANT])
            ->selectRaw("COALESCE(SUM({$a} * {$b}), 0) AS product", [$center, $center])
            ->selectRaw("COALESCE(SUM({$a} * {$a}), 0) AS squares_a", [$center, $center])
            ->selectRaw("COALESCE(SUM({$b} * {$b}), 0) AS squares_b", [$center, $center])
            ->get()
            ->groupBy('user_id')
            ->map(fn (Collection $rows) => [
                ...$this->affinity([
                    'common' => $rows->sum('common'),
                    'product' => $rows->sum('product'),
                    'squares_a' => $rows->sum('squares_a'),
                    'squares_b' => $rows->sum('squares_b'),
                ], $rows->sum('wanted')),
                'categories' => $rows->where('common', '>', 0)->keyBy('category_id')
                    ->map(fn (object $row) => $this->affinity((array) $row))->all(),
            ])
            ->all();
    }

    /**
     * Las primeras coincidencias de between() con cada persona, sin las notas.
     *
     * @param  list<string>  $userIds
     * @return Collection<string, Collection<int, string>> IDs de los títulos por ID de usuario.
     */
    public function matchesWithMany(User $user, array $userIds, int $limit): Collection
    {
        $ranked = $this->sharedVotes($user)
            ->whereIn('vote_b.user_id', $userIds)
            ->where('vote_a.type', Vote::TYPE_VOTE)
            ->whereRaw(self::RATING_A.' >= ?', [config('affinity.matches.min_rating')])
            ->whereRaw(self::RATING_B.' >= ?', [config('affinity.matches.min_rating')])
            ->selectRaw('vote_b.user_id, items.id AS item_id')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY vote_b.user_id ORDER BY vote_a.score + vote_b.score DESC, items.id) AS position');

        return DB::query()->fromSub($ranked, 'ranked')
            ->where('position', '<=', $limit)
            ->orderBy('position')
            ->get()
            ->groupBy('user_id')
            ->map(fn (Collection $rows) => $rows->pluck('item_id'));
    }

    /**
     * Títulos visibles que el usuario (vote_a) y otras personas (vote_b) han valorado, o que los dos tienen en la wishlist.
     */
    private function sharedVotes(User $a): Builder
    {
        return Item::query()
            ->visible()
            ->join('votes as vote_a', fn (JoinClause $join) => $join->on('vote_a.item_id', '=', 'items.id')->where('vote_a.user_id', $a->id))
            ->join('votes as vote_b', 'vote_b.item_id', '=', 'items.id')
            ->whereColumn('vote_a.type', 'vote_b.type')
            ->whereIn('vote_a.type', self::VOTE_TYPES)
            ->toBase();
    }

    /**
     * Sumas de las notas respecto al centro, que es todo lo que necesita affinity().
     *
     * @return array{common: int, product: int, squares_a: int, squares_b: int}
     */
    private function sums(Collection $rated): array
    {
        $center = config('affinity.center');

        return [
            'common' => $rated->count(),
            'product' => $rated->sum(fn (object $vote) => ($vote->rating_a - $center) * ($vote->rating_b - $center)),
            'squares_a' => $rated->sum(fn (object $vote) => ($vote->rating_a - $center) ** 2),
            'squares_b' => $rated->sum(fn (object $vote) => ($vote->rating_b - $center) ** 2),
        ];
    }

    /**
     * @param  array{common: int, product: int, squares_a: int, squares_b: int}  $sums
     * @param  int  $wanted  Títulos que los dos tienen en la wishlist.
     * @return array{percentage: int|null, common: int, missing: int}
     */
    private function affinity(array $sums, int $wanted = 0): array
    {
        $missing = max(0, config('affinity.min_common') - $sums['common']);
        $wishlistPoints = min(config('affinity.wishlist.max_points'), $wanted * config('affinity.wishlist.points'));

        return [
            'percentage' => $missing > 0 ? null : (int) round(min(100, 50 + 50 * $this->similarity($sums) + $wishlistPoints)),
            'common' => $sums['common'],
            'missing' => $missing,
        ];
    }

    /**
     * Similitud de −1 a 1 de las notas respecto al centro, reducida cuando hay pocas.
     */
    private function similarity(array $sums): float
    {
        $squares = $sums['squares_a'] * $sums['squares_b'];

        // Quien lo pone todo en el centro no muestra ningún gusto
        if ($squares == 0) {
            return 0.0;
        }

        return $sums['product'] / sqrt($squares) * $sums['common'] / ($sums['common'] + config('affinity.shrinkage'));
    }

    /**
     * @return list<array{item_id: string, rating_a: int, rating_b: int}>
     */
    private function ratings(Collection $votes): array
    {
        return $votes->map(fn (object $vote) => [
            'item_id' => $vote->item_id,
            'rating_a' => $vote->rating_a,
            'rating_b' => $vote->rating_b,
        ])->values()->all();
    }
}
