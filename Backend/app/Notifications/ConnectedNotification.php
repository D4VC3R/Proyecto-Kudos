<?php

namespace App\Notifications;

use App\Models\User;

/**
 * Aviso de una conexión nueva: la reciben las dos personas cuando las dos han pulsado «Conectar» (ConnectionService).
 */
class ConnectedNotification extends InAppNotification
{
    public const TYPE = 'connected';

    public const PUSH_PREFERENCE = 'push_connections';

    public function __construct(public readonly User $other) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $username = $this->other->publicUsername();

        return [
            'kind' => self::TYPE,
            'title' => 'Tienes una conexión nueva',
            'message' => "{$this->other->username} y tú habéis conectado.",
            // Con el perfil privado no hay página suya que abrir.
            'url' => $username === null ? '/conexiones' : "/u/{$username}",
            'connected_user_id' => $this->other->id,
            'connected_user_name' => $this->other->username,
        ];
    }
}
