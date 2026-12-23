<?php

namespace App\Services\Social;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Services\Items\OnboardingItemsService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Comparación de gustos que ve quien abre el enlace de otra persona.
 */
class ComparisonService
{
    public function __construct(
        private readonly AffinityService $affinityService,
        private readonly OnboardingItemsService $onboardingItemsService,
        private readonly UserBlockService $userBlockService,
    ) {}

    /**
     * Quien invita con ese código. Un enlace anulado o de una cuenta suspendida, o si hay un bloqueo entre los dos, da el
     * mismo 404 que uno que no existe.
     *
     * @throws ModelNotFoundException
     */
    public function inviter(string $code, ?User $viewer): User
    {
        $inviter = User::findByComparisonCode($code);

        if ($inviter === null || $this->userBlockService->isBlocked($viewer, $inviter)) {
            throw (new ModelNotFoundException)->setModel(User::class, [$code]);
        }

        return $inviter;
    }

    /**
     * La afinidad de los dos con sus categorías y sus ítems cargados. Si les faltan títulos en común, `suggestions` trae
     * los populares que ha valorado quien invita y el visitante no ha votado.
     *
     * @return array{
     *     percentage: int|null,
     *     common: int,
     *     missing: int,
     *     categories: Collection<int, array{category: Category, percentage: int|null, common: int, missing: int}>,
     *     matches: Collection<int, array{item: Item, viewer_rating: int, inviter_rating: int}>,
     *     disagreements: Collection<int, array{item: Item, viewer_rating: int, inviter_rating: int}>,
     *     suggestions: Collection<int, Item>
     * }
     */
    public function compare(User $viewer, User $inviter): array
    {
        $affinity = $this->affinityService->between($viewer, $inviter);

        $items = Item::query()
            ->whereKey(array_column([...$affinity['matches'], ...$affinity['disagreements']], 'item_id'))
            ->with(['category', 'userVote' => fn ($vote) => $vote->where('user_id', $viewer->id)])
            ->get()
            ->keyBy('id');

        $withItem = fn (array $votes) => collect($votes)->map(fn (array $vote) => [
            'item' => $items[$vote['item_id']],
            'viewer_rating' => $vote['rating_a'],
            'inviter_rating' => $vote['rating_b'],
        ]);

        return [
            ...$affinity,
            'categories' => Category::query()
                ->whereKey(array_keys($affinity['categories']))
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get()
                ->map(fn (Category $category) => ['category' => $category, ...$affinity['categories'][$category->id]]),
            'matches' => $withItem($affinity['matches']),
            'disagreements' => $withItem($affinity['disagreements']),
            'suggestions' => $affinity['missing'] > 0
                ? $this->onboardingItemsService->itemsRatedBy($inviter, $viewer)
                : collect(),
        ];
    }

    /**
     * Suma uno al recuento anónimo del día (kudos:metrics). La misma persona con el mismo enlace cuenta una vez al día: la
     * página se vuelve a pedir al votar en ella, al conectar y al recuperar el foco.
     */
    public function recordUse(User $viewer, User $inviter): void
    {
        $day = now()->toDateString();

        if (Cache::add("comparison-use:{$day}:{$inviter->id}:{$viewer->id}", true, now()->endOfDay())) {
            DB::table('comparison_uses')->upsert(['day' => $day, 'uses' => 1], ['day'], ['uses' => DB::raw('comparison_uses.uses + 1')]);
        }
    }
}
