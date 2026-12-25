<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Navegador en el que una persona ha activado las push. `endpoint` es la dirección que le da su servicio push, y
 * `p256dh` y `auth`, las claves con las que se cifra lo que se le envía.
 */
class PushSubscription extends Model
{
    use HasUuids;

    protected $fillable = [
        'endpoint',
        'p256dh',
        'auth',
    ];

    protected $hidden = [
        'p256dh',
        'auth',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
