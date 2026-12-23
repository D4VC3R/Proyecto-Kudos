<?php

namespace App\Services\Social;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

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
        return 1 + User::query()
            ->where('total_kudos', '>', $user->total_kudos)
            ->orWhere(fn ($tied) => $tied
                ->where('total_kudos', $user->total_kudos)
                ->whereRaw('(created_at, id) < (?, ?)', [$user->created_at, $user->id]))
            ->count();
    }
}
