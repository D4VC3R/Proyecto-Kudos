<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\LengthAwarePaginator;

/*
 * Representa una categoría / temática de la aplicación.
 * Cada categoría puede tener múltiples ítems asociados.
 * Proporciona métodos para acceder a los ítems activos, contar los ítems y obtener un ranking paginado.
 */
class Category extends Model
{
    use HasFactory, HasUuids;

    /** Tipos del attribute_schema por los que se puede filtrar el catálogo con un valor exacto. */
    private const FILTER_TYPES = ['tags', 'string'];

    /** Lo que se enseña de una categoría dentro de otra cosa. */
    public const SUMMARY = ['id', 'name', 'slug', 'icon'];

    protected $fillable = [
        'name',
        'description',
        'slug',
        'image',
        'attribute_schema',
        'is_active',
        'sort_order',
        'icon',
    ];

    protected $casts = [
        'attribute_schema' => 'array',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    /**
     * Atributos del esquema por los que se puede filtrar el catálogo, por clave.
     * Los numéricos (year y runtime) también llevan filterable, pero se filtran por rango (ListItemsRequest), no por un valor exacto.
     *
     * @return array<string, array{key: string, label: string, type: string}>
     */
    public function filterableAttributes(): array
    {
        return collect($this->attribute_schema ?? [])
            ->filter(fn (array $attribute) => ($attribute['filterable'] ?? false) && in_array($attribute['type'] ?? null, self::FILTER_TYPES, true))
            ->keyBy('key')
            ->all();
    }

    /** Sin él (o loadItemCount()), items_count es null: calcularlo en el modelo sería una consulta por categoría. */
    public function scopeWithItemCount($query)
    {
        return $query->withCount(['items' => fn ($items) => $items->active()]);
    }

    public function loadItemCount(): static
    {
        return $this->loadCount(['items' => fn ($items) => $items->active()]);
    }

    /**
     * Solo las categorías activas: una inactiva no existe para la parte pública de la API.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** Las activas, en el orden en el que se muestran. */
    public function scopeListed($query)
    {
        return $query->active()->orderBy('sort_order')->orderBy('name');
    }

    public function getRankingPaginator(int $perPage = 10): LengthAwarePaginator
    {
        return $this->items()
            ->select(['id', 'category_id', 'name', 'images', 'vote_avg', 'vote_count'])
            ->active()
            ->orderByDesc('bayes_score')
            ->orderByDesc('vote_count')
            ->orderBy('name')
            ->paginate($perPage);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
