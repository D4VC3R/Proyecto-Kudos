<?php

namespace App\Notifications;

/**
 * Aviso de una insignia ganada (BadgeService).
 */
class BadgeEarnedNotification extends InAppNotification
{
    public const TYPE = 'badge_earned';

    /** @param  string  $badge  Constante de UserBadge. */
    public function __construct(public readonly string $badge) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $name = config("kudos.badges.{$this->badge}.name");

        return [
            'kind' => self::TYPE,
            'title' => 'Has ganado una insignia',
            'message' => "La insignia «{$name}» ya es tuya.",
            'url' => '/profile',
            'badge' => $this->badge,
        ];
    }
}
