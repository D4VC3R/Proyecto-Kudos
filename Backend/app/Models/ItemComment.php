<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Representa un comentario realizado por un usuario sobre un ítem.
 * Cada comentario pertenece a un ítem y a un usuario, y puede ser ocultado por moderación.
 * Proporciona relaciones con el ítem y con el usuario que lo creó.
 * Puede ser una respuesta (`parent_id`, un solo nivel) o una reseña (`vote_id`, ligada a la nota del autor).
 * `user_id` es null si el autor borró su cuenta y el comentario tenía respuestas (anonimizado).
 */
class ItemComment extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    public const REVIEW_DUPLICATE_MESSAGE = 'Ya has escrito una reseña de este ítem.';

    // Lo que queda de un comentario con respuestas de otros al borrar la cuenta de su autor: el hueco del hilo.
    public const ANONYMIZED_ATTRIBUTES = [
        'user_id' => null,
        'content' => '[comentario eliminado]',
        'vote_id' => null,
    ];

    protected $attributes = [
        'is_hidden' => false,
    ];

    protected $fillable = [
        'item_id',
        'user_id',
        'content',
        'parent_id',
        'vote_id',
        'is_hidden',
        'hidden_reason',
        'hidden_by',
    ];

    protected $casts = [
        'is_hidden' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Deja el comentario como el de una cuenta borrada, solo en memoria, para quien tiene un bloqueo con su autor:
     * al ser idéntico, no delata el bloqueo.
     */
    public function hideAuthor(): void
    {
        $this->forceFill(self::ANONYMIZED_ATTRIBUTES)->setRelation('user', null)->setRelation('vote', null);
    }

    // Relaciones

    /**
     * Define la relación de pertenencia con el modelo Item.
     * Permite acceder al ítem al que pertenece este comentario.
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * Define la relación de pertenencia con el modelo User para el autor del comentario.
     * Permite acceder al usuario que creó este comentario.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Comentario al que responde este. Es null si es un comentario principal.
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * Respuestas a este comentario (un solo nivel).
     */
    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * Voto del autor al que va ligada la reseña. Es null si no es una reseña.
     */
    public function vote(): BelongsTo
    {
        return $this->belongsTo(Vote::class);
    }

    /**
     * Oculta el comentario por moderación (lo usan el ocultado manual del admin y los reportes).
     */
    public function hideByModerator(string $moderatorId, ?string $reason): void
    {
        $this->update([
            'is_hidden' => true,
            'hidden_reason' => $reason,
            'hidden_by' => $moderatorId,
        ]);
    }
}
