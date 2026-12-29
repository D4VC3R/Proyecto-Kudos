<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * El papel de una persona en un ítem. Una misma persona puede tener varios: dirigir y actuar, por ejemplo.
 *
 * `position` es su orden dentro del papel en la ficha del ítem. Es null si la relación solo se conoce por los créditos
 * de la persona: cuenta para su filmografía, pero no sale en la ficha del ítem.
 */
class ItemCredit extends Model
{
    public const ROLE_DIRECTOR = 'director';

    public const ROLE_CREATOR = 'creator';

    public const ROLE_CAST = 'cast';

    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = null;

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** La persona, solo si tiene ficha propia que enlazar. */
    public function personWithProfile(): BelongsTo
    {
        return $this->person()->withProfile();
    }

    /** Dirección, creación y los primeros del reparto. */
    public function scopeMain(Builder $query): Builder
    {
        return $query->where(fn ($credit) => $credit->where('role', '!=', self::ROLE_CAST)
            ->orWhere('position', '<', config('discovery.people_search.main_cast')));
    }

    /** Lo mismo que scopeMain(), en un papel ya cargado. */
    public function isMain(): bool
    {
        return $this->role !== self::ROLE_CAST
            || ($this->position !== null && $this->position < config('discovery.people_search.main_cast'));
    }

    /** Los de la ficha del ítem: dirección, creación y reparto (el orden alfabético inverso de los papeles). */
    public function scopeForItemDetail(Builder $query): Builder
    {
        return $query->whereNotNull('position')
            ->with(['person:id,uuid,name,photo_path', 'personWithProfile:id,slug'])
            ->orderByDesc('role')
            ->orderBy('position');
    }
}
