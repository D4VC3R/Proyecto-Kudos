<?php

namespace App\Actions\Account;

use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Da de alta un dispositivo para las push. Repetirla con el mismo solo actualiza sus claves.
 */
class SubscribeToPushAction
{
    /** @param  array{endpoint: string, keys: array{p256dh: string, auth: string}}  $data */
    public function execute(User $user, array $data): void
    {
        DB::transaction(function () use ($user, $data) {
            // Otra cuenta que usaba este navegador. Se borra en vez de cambiarla de dueño: los avisos que aún espera la
            // otra persona llevan el id de su suscripción y no deben salir aquí.
            PushSubscription::query()->where('endpoint', $data['endpoint'])->whereNot('user_id', $user->id)->delete();
            $user->pushSubscriptions()->updateOrCreate(['endpoint' => $data['endpoint']], $data['keys']);

            // Los ids van en orden de creación (UUIDv7).
            $user->pushSubscriptions()
                ->whereIn('id', $user->pushSubscriptions()->select('id')->orderByDesc('id')->skip(config('kudos.push.max_devices')))
                ->delete();

            // Lo que ya haya elegido se respeta. Quien los activa ya los conoce: no se le ofrecen más.
            $user->profile()->update(collect(['push_connections', 'push_messages', 'push_releases'])
                ->mapWithKeys(fn (string $preference) => [$preference => DB::raw("COALESCE({$preference}, true)")])
                ->put('push_offer_dismissed', true)
                ->all());
        });
    }
}
