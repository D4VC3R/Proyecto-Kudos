<?php

namespace App\Services\Social;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Regla única del bloqueo entre personas. Actúa en los dos sentidos: da igual quién bloqueó a quién.
 * Todo lo que relacione a dos usuarios la consulta aquí, sin leer `user_blocks` por su cuenta.
 */
class UserBlockService
{
    /**
     * IDs (`user_id`) de las personas con las que el usuario tiene un bloqueo, hecho o recibido. Sirve como subconsulta:
     * `whereNotIn('users.id', $blocks->blockedIds($user))`. Para la administración siempre está vacía: modera, así que lo ve todo.
     */
    public function blockedIds(User $user): Builder
    {
        return DB::table('user_blocks')
            ->selectRaw('CASE WHEN blocker_id = ? THEN blocked_id ELSE blocker_id END AS user_id', [$user->id])
            ->whereAny(['blocker_id', 'blocked_id'], $user->id)
            ->when($user->hasRole('admin'), fn (Builder $query) => $query->whereRaw('FALSE'));
    }

    /**
     * Los mismos IDs, ya consultados, para usarlos varias veces en una petición. Sin sesión no hay ninguno.
     *
     * @return list<string>
     */
    public function blockedIdList(?User $user): array
    {
        return $user !== null ? $this->blockedIds($user)->pluck('user_id')->all() : [];
    }

    /**
     * Indica si hay un bloqueo entre quien mira y otra persona. Sin sesión no lo hay.
     */
    public function isBlocked(?User $viewer, ?User $other): bool
    {
        return $viewer !== null && $other !== null
            && DB::query()->fromSub($this->blockedIds($viewer), 'blocks')->where('user_id', $other->id)->exists();
    }
}
