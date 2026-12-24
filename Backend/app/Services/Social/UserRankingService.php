<?php

namespace App\Services\Social;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ranking global de kudos: el paginador y la posición de un usuario, con el mismo desempate (antigüedad e id).
 */
class UserRankingService
{
    /**
     * Devuelve el paginador del ranking de Kudos global.
     */
    public function paginate(int $perPage = 10, int $page = 1): LengthAwarePaginator
    {
        return User::query()
            ->select(['id', 'username', 'total_kudos', 'created_at'])
            ->with(User::PUBLIC_CARD)
            ->orderByDesc('total_kudos')
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * Calcula la posición (ranking) absoluta del usuario.
     */
    public function rankOf(User $user): int
    {
        return 1 + $this->ahead($user)->count();
    }

    /**
     * Los kudos que faltan para adelantar a quien va justo delante, o `null` si va primero. Igualarlo basta si la
     * cuenta de quien pregunta es la más antigua; si no, hace falta uno más.
     */
    public function kudosToNext(User $user): ?int
    {
        $next = $this->ahead($user)
            ->orderBy('total_kudos')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first(['id', 'total_kudos', 'created_at']);

        if ($next === null) {
            return null;
        }

        $winsTie = [$user->created_at, $user->id] < [$next->created_at, $next->id];

        return $next->total_kudos - $user->total_kudos + ($winsTie ? 0 : 1);
    }

    private function ahead(User $user): Builder
    {
        return User::query()
            ->where('total_kudos', '>', $user->total_kudos)
            ->orWhere(fn ($tied) => $tied
                ->where('total_kudos', $user->total_kudos)
                ->whereRaw('(created_at, id) < (?, ?)', [$user->created_at, $user->id]));
    }
}
