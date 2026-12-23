<?php

namespace App\Actions\Admin;

use App\Models\Item;
use App\Models\User;
use App\Services\Admin\ModerationAuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Acción para cambiar el estado de un ítem desde la moderación y dejar constancia en la auditoría.
 */
class ModerateItemAction
{
    public function __construct(protected ModerationAuditLogger $moderationAuditLogger) {}

    /**
     * Cambia el estado del ítem bloqueando su fila, para que el estado previo auditado sea el real.
     *
     * @param  Item  $item  El ítem a moderar.
     * @param  User  $admin  El administrador que modera.
     * @param  string  $status  El nuevo estado.
     * @param  string|null  $reason  El motivo (opcional).
     * @return Item El ítem actualizado.
     *
     * @throws \Throwable
     */
    public function execute(Item $item, User $admin, string $status, ?string $reason): Item
    {
        return DB::transaction(function () use ($item, $admin, $status, $reason) {
            $locked = Item::query()->lockForUpdate()->findOrFail($item->getKey());

            $previous = $locked->status;
            $locked->update(['status' => $status]);

            $this->moderationAuditLogger->logItemModeration(
                $locked, $admin, 'admin_moderate_item_status', ['from' => $previous, 'to' => $status], $reason
            );

            return $locked->fresh();
        });
    }
}
