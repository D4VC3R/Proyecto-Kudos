<?php

namespace App\Notifications;

use App\Models\Item;
use Illuminate\Notifications\Notification;

/**
 * Base de las notificaciones dentro de la app. Usan el canal database y, las que definen
 * PUSH_PREFERENCE, también el de las push; nunca el correo (legal/cumplimiento.md §4).
 * toArray() devuelve siempre kind, title, message y url (ruta del frontend o null) más los
 * datos propios de cada tipo. No van por cola: insertar una fila es barato y así no dependen
 * del worker. El envío a los dispositivos sí (PushChannel).
 * Cada una define en TYPE el nombre con el que se guarda, que es también su kind.
 */
abstract class InAppNotification extends Notification
{
    /** Columna de `profiles` con la que la persona elige recibirla en sus dispositivos. Null si no se envía a ellos. */
    public const PUSH_PREFERENCE = null;

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return static::PUSH_PREFERENCE === null ? ['database'] : ['database', PushChannel::class];
    }

    public function databaseType(object $notifiable): string
    {
        return static::TYPE;
    }

    /**
     * @return array<string, mixed>
     */
    abstract public function toArray(object $notifiable): array;

    /**
     * Ruta de la ficha en el frontend (/:categorySlug/item/:itemId).
     */
    protected function itemUrl(Item $item): string
    {
        return "/{$item->category->slug}/item/{$item->id}";
    }
}
