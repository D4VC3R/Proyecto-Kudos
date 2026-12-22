<?php

namespace App\Services;

use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;

/**
 * Afinidad entre dos personas a partir de lo que han valorado las dos (docs/adr/0009-afinidad.md).
 * Los parámetros están en config/affinity.php.
 */
class AffinityService
{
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
        [$rated, $wanted] = $this->sharedVotes($a, $b)->partition('type', Vote::TYPE_VOTE);

        $wishlistPoints = min(
            config('affinity.wishlist.max_points'),
            $wanted->count() * config('affinity.wishlist.points')
        );

        return [
            ...$this->affinity($rated, $wishlistPoints),
            'categories' => $rated->groupBy('category_id')->map(fn (Collection $votes) => $this->affinity($votes))->all(),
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
     * Títulos visibles que los dos han valorado o que los dos tienen en la wishlist. La nota sale de votes.score, el dato
     * de referencia mientras exista. El orden por ID hace que los empates salgan igual en los dos sentidos.
     *
     * @return Collection<int, object{item_id: string, category_id: string, type: string, rating_a: int|null, rating_b: int|null}>
     */
    private function sharedVotes(User $a, User $b): Collection
    {
        return Item::query()
            ->visible()
            ->join('votes as vote_a', fn (JoinClause $join) => $join->on('vote_a.item_id', '=', 'items.id')->where('vote_a.user_id', $a->id))
            ->join('votes as vote_b', fn (JoinClause $join) => $join->on('vote_b.item_id', '=', 'items.id')->where('vote_b.user_id', $b->id))
            ->whereColumn('vote_a.type', 'vote_b.type')
            ->whereIn('vote_a.type', [Vote::TYPE_VOTE, Vote::TYPE_WANT])
            ->orderBy('items.id')
            ->selectRaw('items.id AS item_id, items.category_id, vote_a.type')
            ->selectRaw('CAST(vote_a.score * 10 AS integer) AS rating_a, CAST(vote_b.score * 10 AS integer) AS rating_b')
            ->toBase()
            ->get();
    }

    /**
     * @return array{percentage: int|null, common: int, missing: int}
     */
    private function affinity(Collection $rated, int $extraPoints = 0): array
    {
        $common = $rated->count();
        $missing = max(0, config('affinity.min_common') - $common);

        return [
            'percentage' => $missing > 0 ? null : (int) round(min(100, 50 + 50 * $this->similarity($rated) + $extraPoints)),
            'common' => $common,
            'missing' => $missing,
        ];
    }

    /**
     * Similitud de −1 a 1 de las notas respecto al centro, reducida cuando hay pocas.
     */
    private function similarity(Collection $rated): float
    {
        $center = config('affinity.center');
        $product = $squaresA = $squaresB = 0;

        foreach ($rated as $vote) {
            $a = $vote->rating_a - $center;
            $b = $vote->rating_b - $center;
            $product += $a * $b;
            $squaresA += $a ** 2;
            $squaresB += $b ** 2;
        }

        // Quien lo pone todo en el centro no muestra ningún gusto
        if ($squaresA * $squaresB == 0) {
            return 0.0;
        }

        $common = $rated->count();

        return $product / sqrt($squaresA * $squaresB) * $common / ($common + config('affinity.shrinkage'));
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
