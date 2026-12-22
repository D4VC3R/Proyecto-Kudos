<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * «Almas gemelas»: las personas afines del usuario que también lo han activado y son de su mismo grupo de edad.
 */
class SoulmateService
{
    public function __construct(
        private readonly AffinityService $affinityService,
        private readonly UserBlockService $userBlockService,
    ) {}

    /**
     * Página de personas, de más a menos afines; con categoría, por la afinidad en ella.
     *
     * Las candidatas salen de `user_affinities`, pero los porcentajes se calculan al momento: el guardado es de la última
     * noche y podría contradecir a los de las categorías. Como mucho son las `affinity.stored.limit` guardadas, así que se
     * calculan todas y se pagina después: ningún total ni hueco delata a quien se ha quitado.
     *
     * @return LengthAwarePaginator<int, array{
     *     user: User,
     *     percentage: int,
     *     categories: Collection<int, array{category: Category, percentage: int}>,
     *     matches: Collection<int, Item>
     * }>
     */
    public function paginate(User $viewer, string $ageGroup, ?string $categorySlug, int $page): LengthAwarePaginator
    {
        $candidateIds = $this->candidateIds($viewer, $ageGroup);
        $affinities = $this->affinityService->withMany($viewer, $candidateIds);
        $categories = Category::query()->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'slug', 'icon']);
        $categoryId = $categorySlug === null ? null : $categories->firstWhere('slug', $categorySlug)->id;

        $ranked = collect($affinities)
            ->map(fn (array $affinity, string $userId) => [
                'user_id' => $userId,
                'affinity' => $affinity,
                'ranked_by' => $categoryId === null ? $affinity : ($affinity['categories'][$categoryId] ?? null),
            ])
            ->filter(fn (array $entry) => $entry['affinity']['percentage'] > config('affinity.stored.above')
                && ($entry['ranked_by']['percentage'] ?? 0) > config('affinity.stored.above'))
            ->sortBy([['ranked_by.percentage', 'desc'], ['ranked_by.common', 'desc'], ['user_id', 'asc']]);

        $perPage = config('affinity.soulmates.per_page');
        $entries = $ranked->forPage($page, $perPage);
        $userIds = $entries->pluck('user_id')->all();

        $users = User::query()
            ->whereKey($userIds)
            ->with('profile:id,user_id,avatar,biography,is_public')
            ->get(['id', 'username'])
            ->keyBy('id');
        $matches = $this->affinityService->matchesWithMany($viewer, $userIds, config('affinity.soulmates.matches'));
        $items = Item::query()->whereKey($matches->flatten()->unique()->all())->with('category:id,name,slug')
            ->get(['id', 'name', 'category_id'])->keyBy('id');

        return new LengthAwarePaginator(
            $entries->map(fn (array $entry) => [
                'user' => $users[$entry['user_id']],
                'percentage' => $entry['affinity']['percentage'],
                'categories' => $categories
                    ->map(fn (Category $category) => [
                        'category' => $category,
                        'percentage' => $entry['affinity']['categories'][$category->id]['percentage'] ?? null,
                    ])
                    ->whereNotNull('percentage')
                    ->values(),
                'matches' => $matches->get($entry['user_id'], collect())->map(fn (string $itemId) => $items[$itemId]),
            ])->values(),
            $ranked->count(),
            $perPage,
            $page,
        );
    }

    /**
     * Descarta a una persona, que no vuelve a salir. Es idempotente y no la avisa.
     */
    public function dismiss(User $user, User $dismissed): void
    {
        DB::table('soulmate_dismissals')->insertOrIgnore([
            'user_id' => $user->id,
            'dismissed_user_id' => $dismissed->id,
            'created_at' => now(),
        ]);
    }

    /**
     * @return list<string>
     */
    private function candidateIds(User $viewer, string $ageGroup): array
    {
        return User::query()
            ->whereIn('id', DB::table('user_affinities')->where('user_id', $viewer->id)->select('affine_user_id'))
            ->notCurrentlyBanned()
            ->whereNotIn('id', $this->userBlockService->blockedIds($viewer))
            ->whereNotIn('id', DB::table('soulmate_dismissals')->where('user_id', $viewer->id)->select('dismissed_user_id'))
            ->whereHas('profile', fn ($profile) => $profile->where('soulmates_enabled', true)->inAgeGroup($ageGroup))
            ->pluck('id')
            ->all();
    }
}
