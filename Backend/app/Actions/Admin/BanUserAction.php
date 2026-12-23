<?php

namespace App\Actions\Admin;

use App\Jobs\RecalculateUserAffinitiesJob;
use App\Models\User;
use App\Services\Admin\ModerationAuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Acción para banear a un usuario: registra el baneo y cierra todas sus sesiones.
 */
class BanUserAction
{
    public function __construct(protected ModerationAuditLogger $moderationAuditLogger) {}

    /**
     * Banea al usuario y cierra todas sus sesiones en la misma transacción; la auditoría se registra después.
     *
     * @param  User  $user  El usuario a banear.
     * @param  User  $admin  El administrador que banea.
     * @param  bool  $isPermanent  Si el baneo es permanente.
     * @param  int|null  $days  Duración del baneo temporal (se ignora si es permanente).
     * @param  string  $reason  El motivo del baneo.
     * @return User El usuario actualizado.
     *
     * @throws \Throwable
     */
    public function execute(User $user, User $admin, bool $isPermanent, ?int $days, string $reason): User
    {
        DB::transaction(function () use ($user, $admin, $isPermanent, $days, $reason) {
            $user->ban($isPermanent, $days, $reason, $admin->id);

            $user->revokeAllSessions();
        });

        // Sin esperar a la noche: deja de salir entre las personas afines de los demás.
        RecalculateUserAffinitiesJob::dispatch([$user->id]);

        $this->moderationAuditLogger->logUserBanChange($user, $admin, 'ban', [
            'is_permanent' => $isPermanent,
            'days' => $isPermanent ? null : $days,
            'reason' => $reason,
        ]);

        return $user->fresh();
    }
}
