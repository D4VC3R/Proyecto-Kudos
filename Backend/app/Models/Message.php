<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mensaje privado. Su texto no puede salir de la conversación: ni logs, ni avisos, ni jobs, ni administración (que solo ve
 * la copia de los reportados, Report::$message_copy).
 *
 * `position` numera los mensajes de una conversación en el orden en que se guardan, y no se reutiliza al borrar uno.
 */
class Message extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = [
        'sender_id',
        'client_id',
        'position',
        'body',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }
}
