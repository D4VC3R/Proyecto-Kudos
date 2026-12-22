<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Conversación entre dos personas conectadas. Que esté abierta no basta para leerla ni para escribir: eso lo decide
 * ConnectionService::areConnected(), y todo el acceso pasa por ChatService.
 */
class Conversation extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $attributes = [
        'last_position' => 0,
    ];

    protected $fillable = [
        'user_a_id',
        'user_b_id',
    ];

    protected $casts = [
        'closed_at' => 'datetime',
    ];

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('closed_at');
    }
}
