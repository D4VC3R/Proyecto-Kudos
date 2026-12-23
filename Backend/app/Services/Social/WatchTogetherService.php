<?php

namespace App\Services\Social;

use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use App\Services\Items\SimilarItemsService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * «Qué vemos juntos»: lo que dos personas conectadas tienen en las dos wishlist. La wishlist es privada: un título que solo
 * está en una no puede salir nunca. Los parámetros están en config/affinity.php.
 */
class WatchTogetherService
{
    public function __construct(private readonly SimilarItemsService $similarItems) {}

    public function isEnabledBetween(User $user, User $partner): bool
    {
        return $user->profile->wishlist_matches_enabled && $partner->profile->wishlist_matches_enabled;
    }

    /**
     * Las coincidencias y, si son pocas, similares a lo que las dos personas comparten. De estos se quita lo que haya votado
     * cualquiera de las dos, también lo que esté en una sola wishlist.
     *
     * @param  string|null  $category  Slug de la categoría.
     * @return array{matches: Collection<int, Item>, suggestions: Collection<int, Item>}
     */
    public function titlesFor(User $user, User $partner, ?string $category): array
    {
        $shared = fn (Closure $votes) => $this->shared($user, $partner, $category, $votes);

        $matches = $shared(fn (Builder $vote) => $vote->where('type', Vote::TYPE_WANT))
            ->limit(config('affinity.watch_together.limit'))
            ->get();
        $missing = config('affinity.watch_together.fill_to') - $matches->count();

        if ($missing <= 0) {
            return ['matches' => $matches, 'suggestions' => collect()];
        }

        $liked = $shared(
            fn (Builder $vote) => $vote->where('type', Vote::TYPE_VOTE)->where('score', '>=', config('affinity.matches.min_rating') / 10)
        )->limit(config('affinity.watch_together.seeds'))->get();
        // Todas las coincidencias, que aquí son pocas: si se recortaran, la nota media decidiría si hay sugerencias o no.
        $similar = $this->similarItems->distinctUnvotedItems($liked->concat($matches), $missing, $user, $partner);

        return [
            'matches' => $matches,
            // Por turnos entre los orígenes, para que el primero no los ponga todos.
            'suggestions' => collect($similar)
                ->flatMap(fn (Collection $items) => $items->map(fn (Item $item, int $turn) => ['turn' => $turn, 'item' => $item]))
                ->sortBy('turn')
                ->take($missing)
                ->pluck('item'),
        ];
    }

    /**
     * Títulos visibles con un voto de cada una de las dos personas que cumple $votes, del mejor valorado al peor.
     */
    private function shared(User $user, User $partner, ?string $category, Closure $votes): Builder
    {
        return Item::query()
            ->visible()
            ->applyFilters(['category_slug' => $category])
            ->whereHas('votes', fn (Builder $vote) => $votes($vote->where('user_id', $user->id)))
            ->whereHas('votes', fn (Builder $vote) => $votes($vote->where('user_id', $partner->id)))
            ->with('category')
            ->applySorting();
    }
}
