<?php

namespace App\Notifications;

/**
 * Dice su nombre de usuario a quien se registró con el correo, cuando el nombre no hacía falta para entrar
 * (la envía una vez la migración notify_username_to_existing_users).
 */
class UsernameAssignedNotification extends InAppNotification
{
    public const TYPE = 'username_assigned';

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => self::TYPE,
            'title' => "Tu nombre de usuario es {$notifiable->username}",
            'message' => 'Es el que ven los demás y con el que puedes iniciar sesión. Puedes cambiarlo en tu perfil.',
            'url' => '/profile',
        ];
    }
}
