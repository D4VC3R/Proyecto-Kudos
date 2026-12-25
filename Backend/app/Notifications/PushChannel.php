<?php

namespace App\Notifications;

use App\Jobs\SendPushJob;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\Account\PushSender;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Canal que envía un aviso a los dispositivos de la persona, si ella tiene activado ese tipo (PUSH_PREFERENCE). Un job por
 * dispositivo: reintentar uno no repite el aviso en los demás.
 */
class PushChannel
{
    public function send(User $notifiable, InAppNotification $notification): void
    {
        if (! PushSender::isConfigured()) {
            return;
        }

        // Los datos propios de cada tipo no salen: el dispositivo no los necesita.
        $payload = Arr::only($notification->toArray($notifiable), ['kind', 'title', 'message', 'url']);

        // Tras guardar lo que se avisa, y sin que un fallo aquí llegue a quien lo provocó.
        DB::afterCommit(fn () => rescue(function () use ($notifiable, $notification, $payload) {
            PushSubscription::query()
                ->where('user_id', $notifiable->id)
                ->whereIn('user_id', DB::table('profiles')->where($notification::PUSH_PREFERENCE, true)->select('user_id'))
                ->pluck('id')
                ->each(function (string $id) use ($payload) {
                    SendPushJob::dispatch($id, $payload);
                });
        }));
    }
}
