<?php

namespace App\Services\Items;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Siguiente ítem por votar de una categoría. Sale de un lote en caché, ordenado por un peso (popularidad, recencia,
 * calidad y azar) y no al azar.
 */
class NextCategoryItemService
{
    private const CACHE_TTL_SECONDS = 21600;

    private const BATCH_SIZE = 50;

    /**
     * Null si ya ha votado todos los ítems de la categoría.
     *
     * @return array{item: Item, remaining: int, remaining_total: int}|null `remaining` es lo que queda del lote, sin este ítem;
     *                                                                      `remaining_total`, todo lo que queda por votar, con este ítem.
     */
    public function getNextItem(User $user, Category $category): ?array
    {
        $cacheKey = $this->cacheKey($user->id, $category->id);

        $queue = Cache::get($cacheKey, []);

        // Descarta los ítems del lote que ya no son elegibles: votados u omitidos por otra vía (p. ej. desde la ficha),
        // desactivados, con ficha pobre o borrados mientras estaban en la caché
        if (! empty($queue)) {
            $queue = $this->stillEligibleItemIds($user, $category, $queue);
        }

        if (empty($queue)) {
            $queue = $this->generateNewBatch($user, $category);
            // No queda nada por votar: borra el lote antiguo, que ya no tenía ítems elegibles
            if (empty($queue)) {
                Cache::forget($cacheKey);

                return null;
            }
        }
        // El primero no sale del lote al servirlo, sino al dejar de ser elegible: hasta que se vote, vuelve a salir el
        // mismo (p. ej. al volver de su ficha o al recargar).
        $nextItemId = $queue[0];
        Cache::put($cacheKey, $queue, now()->addSeconds(self::CACHE_TTL_SECONDS));

        $item = Item::query()
            ->with(['category', 'creator.profile:id,user_id,is_public'])
            ->find($nextItemId);

        // Por si el ítem fue borrado por un admin mientras estaba en la cola de alguien
        if (! $item) {
            return $this->getNextItem($user, $category);
        }

        return [
            'item' => $item,
            'remaining' => count($queue) - 1,
            'remaining_total' => $this->countRemaining($user, $category),
        ];
    }

    /**
     * No se cachea: es un count por índices y cambia con cada voto.
     */
    public function countRemaining(User $user, Category $category): int
    {
        return $this->eligibleItemsQuery($user, $category)->count();
    }

    /**
     * Es el único sitio con estos criterios, para que el lote, su revisión y el recuento no se separen.
     *
     * @return Builder<Item>
     */
    private function eligibleItemsQuery(User $user, Category $category): Builder
    {
        return Item::query()
            ->where('category_id', $category->id)
            ->active()
            ->discoverable()
            ->whereDoesntHave('votes', fn ($votes) => $votes->where('user_id', $user->id));
    }

    /**
     * Los del lote que siguen siendo elegibles, en el mismo orden.
     */
    private function stillEligibleItemIds(User $user, Category $category, array $queue): array
    {
        $eligibleIds = $this->eligibleItemsQuery($user, $category)->whereIn('id', $queue)->pluck('id')->all();

        return array_values(array_intersect($queue, $eligibleIds));
    }

    /**
     * Candidatos (una sola consulta UNION): ≈300 por popularidad y ≈100 al azar. El peso de cada uno sale de
     * discovery.queue_weights y se toman los 50 de más peso.
     *
     * @return array<int, string>
     */
    private function generateNewBatch(User $user, Category $category): array
    {
        $eligible = $this->eligibleItemsQuery($user, $category)
            ->select(['id', 'popularity', 'released_at', 'quality_score']);

        // Una sola consulta: los más populares más unos cuantos al azar. UNION (sin ALL) quita los repetidos.
        $popular = (clone $eligible)
            ->orderByDesc('popularity')
            ->orderBy('id')
            ->limit(config('discovery.queue_candidates.popular'))
            ->toBase();
        $random = (clone $eligible)
            ->inRandomOrder()
            ->limit(config('discovery.queue_candidates.random'))
            ->toBase();

        // Orden estable antes de sortear: con mt_srand() el lote es reproducible (tests)
        $candidates = $popular->union($random)->get()
            ->sortBy('id', SORT_STRING)
            ->values();

        if ($candidates->isEmpty()) {
            return [];
        }

        $weights = config('discovery.queue_weights');
        $maxPopularity = (float) $candidates->max('popularity');
        $today = CarbonImmutable::today();

        return $candidates
            ->map(fn ($candidate) => [
                'id' => $candidate->id,
                'weight' => (float) $weights['pop'] * $this->popularityScore((float) $candidate->popularity, $maxPopularity)
                    + (float) $weights['new'] * $this->recencyScore(
                        $candidate->released_at !== null ? CarbonImmutable::parse($candidate->released_at) : null,
                        $today
                    )
                    + (float) $weights['qual'] * ((int) $candidate->quality_score / 100)
                    + (float) $weights['rand'] * (mt_rand() / mt_getrandmax()),
            ])
            ->sortByDesc('weight')
            ->take(self::BATCH_SIZE)
            ->pluck('id')
            ->values()
            ->all();
    }

    /**
     * Popularidad normalizada (0–1) en escala logarítmica respecto a la más alta de los candidatos:
     * la popularidad de TMDB tiene una cola larga y en escala lineal casi todo quedaría en 0.
     */
    public function popularityScore(float $popularity, float $maxPopularity): float
    {
        if ($maxPopularity <= 0) {
            return 0.0;
        }

        return min(1.0, log1p(max(0.0, $popularity)) / log1p($maxPopularity));
    }

    /**
     * Recencia (0–1): 1 si el lanzamiento es de los últimos discovery.queue_recency.full_days días o futuro;
     * baja en línea recta hasta 0 a los discovery.queue_recency.zero_years años. Sin fecha, 0.
     */
    public function recencyScore(?CarbonInterface $releasedAt, CarbonInterface $today): float
    {
        if ($releasedAt === null) {
            return 0.0;
        }

        $fullFrom = $today->copy()->subDays(config('discovery.queue_recency.full_days'));
        $zeroAt = $today->copy()->subYears(config('discovery.queue_recency.zero_years'));

        if ($releasedAt->greaterThanOrEqualTo($fullFrom)) {
            return 1.0;
        }
        if ($releasedAt->lessThanOrEqualTo($zeroAt)) {
            return 0.0;
        }

        return abs($zeroAt->diffInDays($releasedAt)) / abs($zeroAt->diffInDays($fullFrom));
    }

    private function cacheKey(string $userId, string $categoryId): string
    {
        return "next-item-queue:{$userId}:{$categoryId}";
    }
}
