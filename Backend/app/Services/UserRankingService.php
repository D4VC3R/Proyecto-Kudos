<?php

namespace App\Services;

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
            ->select(['id', 'name', 'username', 'total_kudos', 'created_at'])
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
        $usersAhead = User::query()
            ->where(function ($query) use ($user) {
                $query->where('total_kudos', '>', $user->total_kudos)
                    ->orWhere(function ($tieBreaker) use ($user) {
                        $tieBreaker->where('total_kudos', $user->total_kudos)
                            ->where(function ($sameKudos) use ($user) {
                                $sameKudos->where('created_at', '<', $user->created_at)
                                    ->orWhere(function ($sameTimestamp) use ($user) {
                                        $sameTimestamp->where('created_at', $user->created_at)
                                            ->where('id', '<', $user->id);
                                    });
                            });
                    });
            })
            ->count();

        return $usersAhead + 1;
    }
}
