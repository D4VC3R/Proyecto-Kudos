<?php

namespace App\Services\Items;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use App\Services\Social\UserBlockService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Recomendaciones por contenido, "Porque te gustó X" (valoraciones altas) y "Porque quieres ver X" (wishlist), y por
 * personas afines, "A tus almas gemelas les encanta…".
 */
class RecommendationService
{
    public const STRATEGY_CONTENT = 'content';

    public const STRATEGY_POPULAR = 'popular';

    // Motivo de cada fila
    public const REASON_RATING = 'rating';

    public const REASON_WISHLIST = 'wishlist';

    public const REASON_AFFINITY = 'affinity';

    public const REASON_POPULAR = 'popular';

    public function __construct(
        private readonly SimilarItemsService $similarItems,
        private readonly OnboardingItemsService $onboardingItems,
        private readonly UserBlockService $blocks
    ) {}

    /**
     * Filas de recomendaciones de un usuario, sin ítems que haya votado (de ningún tipo), sin repetir ítems entre filas
     * y omitiendo las vacías. Primero las de similares, una por origen visible y hasta discovery.recommendations.seeds:
     * los orígenes son sus últimas valoraciones (votes.updated_at) con nota >= 'min_score', si tiene al menos
     * 'min_liked', y detrás sus últimos votos want (hasta 'wishlist_seeds'). Después, la de sus personas afines y, sin
     * filas de valoraciones, una de populares de sus intereses; las dos con because = null.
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
        $groups = $ratingRows->concat($wishlistRows)->values();
        $groups = $groups->concat($this->affinityRows($user, $this->shownIds($groups)));

        if ($ratingRows->isEmpty()) {
            $groups = $groups->concat($this->popularRows($user, $this->shownIds($groups)));
        }

        return [
            'strategy' => $rows->isEmpty() ? self::STRATEGY_POPULAR : self::STRATEGY_CONTENT,
            'groups' => $groups->all(),
        ];
    }

    /**
     * @param  Collection<int, array{items: Collection<int, Item>}>  $groups
     * @return array<int, string>
     */
    private function shownIds(Collection $groups): array
    {
        return $groups->flatMap(fn (array $group) => $group['items']->pluck('id'))->all();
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
     * Fila de lo que ha gustado a sus personas afines (ninguna si no hay ítems), por turnos entre las categorías. Los
     * votos pueden ser privados: cada ítem necesita 'min_people' personas, contadas sin las bloqueadas ni las baneadas,
     * y ni cuántas son ni el peso salen de la consulta. Sin caché, para que un bloqueo se note al momento.
     *
     * @param  array<int, string>  $excludeIds  Ítems que ya salen en otra fila.
     * @return array<int, array{reason: string, because: null, items: Collection<int, Item>}>
     */
    private function affinityRows(User $user, array $excludeIds): array
    {
        $liked = DB::table('user_affinities')
            ->join('votes', 'votes.user_id', '=', 'user_affinities.affine_user_id')
            ->where('user_affinities.user_id', $user->id)
            ->whereIn('user_affinities.affine_user_id', User::query()->notCurrentlyBanned()->select('id'))
            ->whereNotIn('user_affinities.affine_user_id', $this->blocks->blockedIds($user))
            ->where('votes.type', Vote::TYPE_VOTE)
            ->where('votes.score', '>=', config('discovery.recommendations.min_score', 80) / 10)
            ->groupBy('votes.item_id')
            ->havingRaw('COUNT(*) >= ?', [(int) config('discovery.recommendations.min_people', 3)])
            ->select('votes.item_id')
            // Solo pesa lo que pasa del 50 %, la afinidad neutra: si no, contaría más cuántas son que lo afines que son
            ->selectRaw('SUM(user_affinities.percentage - 50) AS weight');

        $items = Item::query()
            ->select('items.*')
            ->joinSub($liked, 'liked', 'liked.item_id', '=', 'items.id')
            ->join('categories', 'categories.id', '=', 'items.category_id')
            ->visible()
            ->discoverable()
            ->whereNotIn('items.id', $excludeIds)
            ->whereDoesntHave('votes', fn ($votes) => $votes->where('user_id', $user->id))
            ->orderByRaw('ROW_NUMBER() OVER (PARTITION BY items.category_id ORDER BY liked.weight DESC, items.id)')
            ->orderBy('categories.sort_order')
            ->orderBy('categories.name')
            ->limit((int) config('discovery.recommendations.items_per_group', 12))
            ->with('category')
            ->get()
            ->each(fn (Item $item) => $item->setRelation('userVote', null))
            ->toBase();

        return $items->isEmpty() ? [] : [['reason' => self::REASON_AFFINITY, 'because' => null, 'items' => $items]];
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
