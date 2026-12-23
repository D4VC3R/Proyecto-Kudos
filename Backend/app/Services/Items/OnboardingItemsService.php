<?php

namespace App\Services\Items;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Support\Collection;

/**
 * Servicio que elige los ítems del speed-rating del onboarding.
 */
class OnboardingItemsService
{
    /**
     * Ítems para el speed-rating del onboarding: los más populares (popularity desc, id como desempate)
     * de cada categoría activa elegida, activos, descubribles (quality_score suficiente), sin borrar y
     * sin voto de ningún tipo del usuario. Se reparten por turnos entre las categorías (orden sort_order, name):
     * el 1.º de cada una, después el 2.º… Si una categoría se queda sin ítems, las demás completan el cupo.
     *
     * @param  User|null  $user  Usuario que hace el onboarding, o null (portada sin sesión): sin usuario no se excluye nada.
     * @param  array<int, string>  $categorySlugs  Slugs de las categorías elegidas.
     * @param  int|null  $limit  Máximo de ítems (por defecto discovery.onboarding_items).
     * @param  array<int, string>  $excludeIds  Ítems que no deben salir.
     * @param  User|null  $ratedBy  Solo los ítems que ha valorado esta persona.
     * @return Collection<int, Item>
     */
    public function popularItems(?User $user, array $categorySlugs, ?int $limit = null, array $excludeIds = [], ?User $ratedBy = null): Collection
    {
        $limit ??= (int) config('discovery.onboarding_items', 10);

        if ($limit <= 0) {
            return collect();
        }

        $categories = Category::query()
            ->whereIn('slug', $categorySlugs)
            ->active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id']);

        if ($categories->isEmpty()) {
            return collect();
        }

        // Una consulta por categoría (son pocas). userVote cargado para que ItemListResource dé can_vote = true.
        $perCategory = $categories->map(fn (Category $category) => Item::query()
            ->where('category_id', $category->id)
            ->where('status', Item::STATUS_ACTIVE)
            ->discoverable()
            ->when($user, fn ($query) => $query->whereDoesntHave('votes', fn ($votes) => $votes->where('user_id', $user->id)))
            ->when($excludeIds !== [], fn ($query) => $query->whereNotIn('id', $excludeIds))
            ->when($ratedBy, fn ($query) => $query->whereHas('votes', fn ($votes) => $votes->where('user_id', $ratedBy->id)->where('type', Vote::TYPE_VOTE)))
            ->orderByDesc('popularity')
            ->orderBy('id')
            ->limit($limit)
            ->with(['category'])
            ->when($user, fn ($query) => $query->with(['userVote' => fn ($vote) => $vote->where('user_id', $user->id)]))
            ->get()
            ->values());

        // Reparto por turnos: el 1.º de cada categoría, después el 2.º…
        $result = collect();

        for ($round = 0; $result->count() < $limit; $round++) {
            $added = false;

            foreach ($perCategory as $items) {
                if ($result->count() >= $limit) {
                    break;
                }

                if (isset($items[$round])) {
                    $result->push($items[$round]);
                    $added = true;
                }
            }

            if (! $added) {
                break;
            }
        }

        return $result->values();
    }

    /**
     * Ítems del onboarding de quien se registra desde un enlace de comparación: primero los que ha valorado quien le
     * invita, de cualquier categoría (así llegan antes al mínimo en común), y después los populares de las elegidas.
     *
     * @param  array<int, string>  $categorySlugs
     * @return Collection<int, Item>
     */
    public function invitedItems(User $user, User $inviter, array $categorySlugs): Collection
    {
        $rated = $this->itemsRatedBy($inviter, $user);

        return $rated->concat($this->popularItems(
            $user,
            $categorySlugs,
            (int) config('discovery.onboarding_items', 10) - $rated->count(),
            $rated->pluck('id')->all(),
        ));
    }

    /**
     * Populares que ha valorado $rater y que $user no ha votado, repartidos entre todas las categorías.
     *
     * @return Collection<int, Item>
     */
    public function itemsRatedBy(User $rater, User $user): Collection
    {
        return $this->popularItems($user, Category::query()->active()->pluck('slug')->all(), ratedBy: $rater);
    }
}
