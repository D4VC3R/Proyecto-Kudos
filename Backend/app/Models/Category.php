<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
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

    protected $table = 'categories';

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

    /**
     * Define la relación uno a muchos con los ítems.
     * Permite acceder a todos los ítems asociados a esta categoría.
     */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    /*
     * Relación uno a muchos con propuestas.
     */
    public function proposals(): HasMany
    {
        return $this->hasMany(Proposal::class);
    }

    /**
     * Atributos del esquema por los que se puede filtrar el catálogo, por clave.
     * Los numéricos (year) también llevan filterable, pero un valor exacto no sirve para ellos: piden un rango.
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

    /**
     * Solo devuelve el recuento si la consulta lo trae (withItemCount() o loadItemCount()).
     * Calcularlo aquí lanzaría una consulta por cada categoría anidada en los listados de ítems.
     */
    protected function itemsCount(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->attributes['items_count'] ?? null
        );
    }

    public function scopeWithItemCount($query)
    {
        return $query->withCount(['items as items_count' => function ($query) {
            $query->where('status', Item::STATUS_ACTIVE);
        }]);
    }

    /**
     * Solo las categorías activas: una inactiva no existe para la parte pública de la API.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Carga en una categoría ya obtenida el mismo recuento de ítems activos que withItemCount().
     */
    public function loadItemCount(): static
    {
        return $this->loadCount(['items as items_count' => function ($query) {
            $query->where('status', Item::STATUS_ACTIVE);
        }]);
    }

    /**
     * Obtiene el ranking paginado de los ítems de esta categoría, ordenado por bayes_score, vote_count y nombre.
     */
    public function getRankingPaginator(int $perPage = 10): LengthAwarePaginator
    {
        return $this->items()
            ->select([
                'id',
                'category_id',
                'name',
                'vote_avg',
                'vote_count',
            ])
            ->where('status', Item::STATUS_ACTIVE)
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
