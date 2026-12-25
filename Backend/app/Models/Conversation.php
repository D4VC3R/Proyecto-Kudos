<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Conversación entre dos personas conectadas. Que esté abierta no basta para leerla ni para escribir: eso lo decide
 * ConnectionService::areConnected(), y todo el acceso pasa por ChatService. Si una de las dos borra su cuenta, su columna
 * queda en null y la otra persona conserva la conversación, solo para leerla.
 */
class Conversation extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    private const DELETED_ACCOUNT = ['username' => 'Cuenta borrada'];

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

    public function userA(): BelongsTo
    {
        return $this->belongsTo(User::class)->withDefault(self::DELETED_ACCOUNT);
    }

    public function userB(): BelongsTo
    {
        return $this->belongsTo(User::class)->withDefault(self::DELETED_ACCOUNT);
    }

    /**
     * La otra persona; si borró su cuenta, un User sin id que se llama «Cuenta borrada».
     */
    public function partnerOf(User $user): User
    {
        return $this->user_a_id === $user->id ? $this->userB : $this->userA;
    }

    /**
     * Columna con la posición del último mensaje que ha leído esa persona.
     */
    public function readColumnOf(User $user): string
    {
        return $this->user_a_id === $user->id ? 'user_a_read_position' : 'user_b_read_position';
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('closed_at');
    }

    public function scopeOf(Builder $query, User $user): Builder
    {
        return $query->whereAny(['user_a_id', 'user_b_id'], $user->id);
    }
}
