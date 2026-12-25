<?php

namespace App\Notifications;

/**
 * Aviso de que el total de kudos ha llegado a otro nivel (KudosService).
 */
class LevelReachedNotification extends InAppNotification
{
    public const TYPE = 'level_reached';

    /** @param  array{number: int, name: string, min_kudos: int}  $level  El de KudosLevel. */
    public function __construct(public readonly array $level) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => self::TYPE,
            'title' => 'Has subido de nivel',
            'message' => "Ya eres «{$this->level['name']}».",
            'url' => '/profile',
            'level' => $this->level['number'],
        ];
    }
}
