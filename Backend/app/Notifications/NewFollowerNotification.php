<?php

namespace App\Notifications;

use App\Models\User;

/**
 * Aviso de que alguien ha empezado a seguir al usuario (lo envía FollowUserAction, que se encarga de que sea uno por persona).
 */
class NewFollowerNotification extends InAppNotification
{
    public const TYPE = 'new_follower';

    public function __construct(public readonly User $follower) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        // Con el perfil privado no hay página suya que abrir: se abre la del usuario, que tiene la lista de seguidores.
        $username = $this->follower->publicUsername() ?? $notifiable->username;

        return [
            'kind' => self::TYPE,
            'title' => 'Alguien te sigue',
            'message' => "{$this->follower->username} ha empezado a seguirte.",
            'url' => "/u/{$username}",
            'follower_id' => $this->follower->id,
            'follower_name' => $this->follower->username,
        ];
    }
}
