<?php

namespace App\Models;

use App\Services\Account\CulturalDnaService;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Representa la interacción de un usuario con un ítem. Tipos:
 * - vote: lo conozco y lo valoro (lleva puntuación).
 * - want: me interesa (wishlist), sin puntuación.
 * - not_interested: no me interesa, sin puntuación.
 * - skip: valor heredado; la API lo normaliza a not_interested.
 * Proporciona relaciones con el usuario que realizó el voto y el ítem votado.
 */
class Vote extends Model
{
    use HasFactory, HasUuids;

    public const TYPE_VOTE = 'vote';

    public const TYPE_SKIP = 'skip';

    public const TYPE_WANT = 'want';

    public const TYPE_NOT_INTERESTED = 'not_interested';

    // Tipos que llevan nota y cuentan para las medias y los kudos
    public const RATED_TYPES = [self::TYPE_VOTE];

    // not_interested y su valor heredado skip (la API ya no guarda skip, pero el CHECK lo admite)
    public const NOT_INTERESTED_TYPES = [self::TYPE_NOT_INTERESTED, self::TYPE_SKIP];

    protected $fillable = [
        'user_id',
        'item_id',
        'type',
        'rating',
        'imported_at',
    ];

    protected $casts = [
        'rating' => 'integer',
        'imported_at' => 'datetime',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];

    protected static function booted(): void
    {
        // Después del commit: antes, otra petición volvería a guardar en la caché el ADN sin este voto.
        $forgetDna = fn (Vote $vote) => DB::afterCommit(fn () => CulturalDnaService::forgetCache($vote->user_id));

        static::saved($forgetDna);
        static::deleted($forgetDna);
    }

    public function scopeApplyFilters($query, array $filters)
    {
        return $query
            ->when(! empty($filters['type']), function ($q) use ($filters) {
                // skip es el valor heredado de not_interested: filtrar por cualquiera de los dos devuelve ambos
                if (in_array($filters['type'], self::NOT_INTERESTED_TYPES, true)) {
                    $q->whereIn('type', self::NOT_INTERESTED_TYPES);
                } else {
                    $q->where('type', $filters['type']);
                }
            })
            ->when(! empty($filters['category_slug']), function ($q) use ($filters) {
                $q->whereHas('item.category', fn ($catQuery) => $catQuery->where('slug', $filters['category_slug']));
            })
            ->when(! empty($filters['search']), fn ($q) => $q->whereHas('item', fn ($itemQuery) => $itemQuery->search($filters['search'])))
            // Lo que se puede abrir y ya ha salido en esa fecha: sin fecha de lanzamiento cuenta como disponible
            ->when(! empty($filters['available_on']), function ($q) use ($filters) {
                $q->whereHas('item', fn ($itemQuery) => $itemQuery->visible()->where(fn ($sub) => $sub->whereNull('released_at')
                    ->orWhere('released_at', '<=', $filters['available_on'])));
            })
            ->when(! empty($filters['exclude_item_id']), fn ($q) => $q->where('item_id', '!=', $filters['exclude_item_id']));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
