<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Comparación de gustos que ve quien abre el enlace de otra persona.
 */
class ComparisonService
{
    public function __construct(
        private readonly AffinityService $affinityService,
        private readonly OnboardingItemsService $onboardingItemsService,
    ) {}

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
}
