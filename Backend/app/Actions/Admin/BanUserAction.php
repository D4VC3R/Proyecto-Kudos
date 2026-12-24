<?php

namespace App\Actions\Admin;

use App\Jobs\RecalculateUserAffinitiesJob;
use App\Models\User;
use App\Services\Admin\ModerationAuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Acción para suspender a un usuario: registra la suspensión y cierra todas sus sesiones.
 */
class BanUserAction
{
    public function __construct(protected ModerationAuditLogger $moderationAuditLogger) {}

    /**
     * Banea al usuario y cierra todas sus sesiones en la misma transacción; la auditoría se registra después.
     *
     * @param  int  $days  Duración de la suspensión temporal: no cuenta si es permanente.
     */
    public function execute(User $user, User $admin, bool $isPermanent, int $days, string $reason): User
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
