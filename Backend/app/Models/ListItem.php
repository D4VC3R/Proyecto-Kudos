<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Entrada de una lista: un ítem en una posición, con una nota opcional.
 */
class ListItem extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = ['list_id', 'item_id', 'position', 'note'];

    protected $casts = [
        'position' => 'integer',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /** Las de ítems que se pueden mostrar: activos, sin borrar y de una categoría activa. */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->whereHas('item', fn ($item) => $item->visible());
    }
}
