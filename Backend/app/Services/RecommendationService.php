<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Recomendaciones por contenido "Porque te gustó X" (valoraciones altas) y "Porque quieres ver X" (wishlist).
 */
class RecommendationService
{
    public const STRATEGY_CONTENT = 'content';

    public const STRATEGY_POPULAR = 'popular';

    // Motivo de cada fila
    public const REASON_RATING = 'rating';

    public const REASON_WISHLIST = 'wishlist';

    public const REASON_POPULAR = 'popular';

    public function __construct(
        private readonly SimilarItemsService $similarItems,
        private readonly OnboardingItemsService $onboardingItems
    ) {}

    /**
     * Filas de recomendaciones de un usuario, hasta discovery.recommendations.seeds. Cada origen visible genera una
     * fila con sus similares sin voto del usuario (de ningún tipo), sin repetir ítems entre filas y omitiendo las
     * filas vacías. Los orígenes son sus últimas valoraciones (votes.updated_at) con nota >= 'min_score', si tiene al
     * menos 'min_liked', y detrás sus últimos votos want (hasta 'wishlist_seeds'). Sin filas de valoraciones, cierra
     * una fila de populares de sus intereses con because = null.
     *
     * @return array{strategy: string, groups: array<int, array{reason: string, because: Item|null, items: Collection<int, Item>}>}
     */
    public function forUser(User $user): array
    {
        $maxRows = (int) config('discovery.recommendations.seeds', 5);
        $minLiked = (int) config('discovery.recommendations.min_liked', 3);

        $liked = $this->latestVotes($user, Vote::TYPE_VOTE, max($maxRows, $minLiked))
            // Por score y no por rating, que la imagen anterior no actualiza
            ->where('score', '>=', config('discovery.recommendations.min_score', 80) / 10)
            ->get();
        $liked = $liked->count() < $minLiked ? $liked->take(0) : $liked->take($maxRows);

        $wanted = $this->latestVotes($user, Vote::TYPE_WANT, min($maxRows, (int) config('discovery.recommendations.wishlist_seeds', 2)))->get();

        // Las valoraciones que ceden su sitio a la wishlist van al final: solo salen si alguna fila anterior queda
        // vacía, y así no le quitan ítems a la wishlist.
        $reserved = $maxRows - $wanted->count();
        $votes = $liked->take($reserved)->concat($wanted)->concat($liked->skip($reserved))->load('item.category');

        // user_vote del "porque…" = el voto del usuario
        $seeds = $votes->map(fn (Vote $vote) => $vote->item->setRelation('userVote', $vote));

        // Similares no votados (ningún tipo) y sin repetir entre filas, de todas las filas a la vez
        $similar = $this->similarItems->distinctUnvotedItems(
            $seeds,
            (int) config('discovery.recommendations.items_per_group', 12),
            $user
        );

        $rows = $seeds
            ->filter(fn (Item $seed) => isset($similar[$seed->id]))
            ->map(fn (Item $seed) => [
                'reason' => $seed->userVote->type === Vote::TYPE_WANT ? self::REASON_WISHLIST : self::REASON_RATING,
                'because' => $seed,
                'items' => $similar[$seed->id],
            ]);

        $wishlistRows = $rows->where('reason', self::REASON_WISHLIST);
        $ratingRows = $rows->where('reason', self::REASON_RATING)->take($maxRows - $wishlistRows->count());
        $groups = $ratingRows->concat($wishlistRows)->values()->all();

        if ($ratingRows->isEmpty()) {
            $shownIds = $wishlistRows->flatMap(fn (array $row) => $row['items']->pluck('id'))->all();
            $groups = [...$groups, ...$this->popularRows($user, $shownIds)];
        }

        return [
            'strategy' => $rows->isEmpty() ? self::STRATEGY_POPULAR : self::STRATEGY_CONTENT,
            'groups' => $groups,
        ];
    }

    /**
     * Últimos votos de un tipo del usuario, solo de ítems visibles: activos, sin borrar y de categorías activas.
     *
     * @return Builder<Vote>
     */
    private function latestVotes(User $user, string $type, int $limit): Builder
    {
        return Vote::query()
            ->where('user_id', $user->id)
            ->where('type', $type)
            ->whereHas('item', fn ($query) => $query->visible())
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(max(0, $limit));
    }

    /**
     * Fila de populares (ninguna si no quedan ítems): los de las categorías activas de sus intereses o, sin ellas,
     * de todas las categorías activas. Reutiliza el reparto del onboarding (OnboardingItemsService::popularItems).
     *
     * @param  array<int, string>  $excludeIds  Ítems que ya salen en otra fila.
     * @return array<int, array{reason: string, because: null, items: Collection<int, Item>}>
     */
    private function popularRows(User $user, array $excludeIds): array
    {
        $interests = $user->profile()->first()?->interests ?? [];
        $slugs = Category::query()->whereIn('slug', is_array($interests) ? $interests : [])->active()->pluck('slug')->all();

        // Sin intereses (o todos inactivos): populares de todas las categorías activas
        if ($slugs === []) {
            $slugs = Category::query()->active()->pluck('slug')->all();
        }

        $items = $this->onboardingItems->popularItems(
            $user,
            $slugs,
            (int) config('discovery.recommendations.popular_limit', 12),
            $excludeIds
        );

        return $items->isEmpty() ? [] : [['reason' => self::REASON_POPULAR, 'because' => null, 'items' => $items]];
    }
}
