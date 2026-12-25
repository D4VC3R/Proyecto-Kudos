<?php

namespace App\Notifications;

use Illuminate\Support\Str;

/**
 * Aviso de que un contenido del usuario se ha ocultado o eliminado por moderación (la dispara ResolveReportAction).
 */
class ContentRemovedNotification extends InAppNotification
{
    public const TYPE = 'content_removed';

    public const ACTION_HIDDEN = 'hidden';

    public const ACTION_DELETED = 'deleted';

    /**
     * @param  string  $contentType  'comment' | 'list' | 'profile' | 'message'
     * @param  string  $contentExcerpt  de un mensaje privado, solo su fecha: el texto no sale de la conversación
     * @param  string  $action  self::ACTION_HIDDEN | self::ACTION_DELETED
     * @param  string|null  $appealContact  vía de reclamación (correo del aviso legal); lo pasa ResolveReportAction
     */
    public function __construct(
        public readonly string $contentType,
        public readonly string $contentExcerpt,
        public readonly string $action,
        public readonly string $reason,
        public readonly ?string $appealContact = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $hidden = $this->action === self::ACTION_HIDDEN;
        $excerpt = Str::limit($this->contentExcerpt, 100);

        // Borrar un perfil no elimina la cuenta, sino que vacía su contenido público.
        $subject = match ($this->contentType) {
            'comment' => "Tu comentario «{$excerpt}»",
            'list' => "Tu lista «{$excerpt}»",
            'profile' => "El contenido de tu perfil «{$excerpt}»",
            'message' => "Tu mensaje privado del {$excerpt}",
            default => "Tu contenido «{$excerpt}»",
        };

        $message = sprintf(
            '%s se ha %s. Motivo: %s.',
            $subject,
            $hidden ? 'ocultado' : 'eliminado',
            rtrim($this->reason, '. '),
        );

        if ($this->appealContact) {
            $message .= " Si no estás de acuerdo, puedes reclamar escribiendo a {$this->appealContact}.";
        }

        return [
            'kind' => self::TYPE,
            'title' => $hidden ? 'Hemos ocultado tu contenido' : 'Hemos eliminado tu contenido',
            'message' => $message,
            'url' => null,
            'content_type' => $this->contentType,
            'content_excerpt' => $excerpt,
            'action' => $this->action,
            'reason' => $this->reason,
            'appeal_contact' => $this->appealContact,
        ];
    }
}
