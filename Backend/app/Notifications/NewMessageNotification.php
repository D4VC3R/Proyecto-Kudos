<?php

namespace App\Notifications;

use App\Models\User;

/**
 * Aviso de un mensaje privado (PushNewMessageJob). Solo push: dentro de la web ya están los no leídos. Dice de quién es, nunca
 * su texto.
 */
class NewMessageNotification extends InAppNotification
{
    public const TYPE = 'message';

    public const PUSH_PREFERENCE = 'push_messages';

    public function __construct(public readonly User $sender) {}

    public function via(object $notifiable): array
    {
        return [PushChannel::class];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => self::TYPE,
            'title' => 'Mensaje nuevo',
            'message' => "{$this->sender->username} te ha escrito.",
            'url' => "/mensajes/{$this->sender->id}",
            'connected_user_id' => $this->sender->id,
        ];
    }
}
