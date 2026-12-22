<?php

namespace App\Models;

use App\Models\Concerns\HasUniqueSlug;
use App\Services\ItemQualityScorer;
use App\Support\Like;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/*
 * Representa un ítem dentro de una categoría.
 * Cada ítem tiene un creador (usuario), pertenece a una categoría y puede tener múltiples votos y comentarios.
 * Proporciona métodos para aplicar filtros y ordenamientos en las consultas, así como relaciones con otros modelos.
 */
class Item extends Model
{
    use HasFactory, HasUniqueSlug, HasUuids, SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    protected $attributes = [
        'status' => self::STATUS_ACTIVE,
        'vote_avg' => 0,
        'vote_count' => 0,
        'bayes_score' => 0,
        'quality_score' => 0,
    ];

    protected $fillable = [
        'name',
        'description',
        'images',
        'status',
        'vote_avg',
        'vote_count',
        'bayes_score',
        'creator_id',
        'category_id',
        'slug',
        'original_title',
        'released_at',
        'attributes',
        'popularity',
        'wikidata_id',
        'description_source',
        'description_url',
        'last_synced_at',
    ];

    protected $casts = [
        'images' => 'array',
        'vote_avg' => 'float',
        'vote_count' => 'integer',
        'bayes_score' => 'float',
        'quality_score' => 'integer',
        'attributes' => 'array',
        'released_at' => 'date',
        'last_synced_at' => 'datetime',
        'popularity' => 'float',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /*
     * Al crear genera el slug si no viene informado; WithoutModelEvents impide que se ejecute en los seeders.
     * Recalcula quality_score al guardar si cambian los campos que lo determinan:
     * imágenes, descripción, released_at o attributes.
     */
    protected static function booted(): void
    {
        static::creating(function (Item $item) {
            if (blank($item->getAttribute('slug'))) {
                $item->setAttribute('slug', static::generateUniqueSlug((string) $item->name, static::slugYear($item)));
            }
        });

        static::saving(function (Item $item) {
            if ($item->isDirty(['images', 'description', 'released_at', 'attributes'])) {
                $item->quality_score = app(ItemQualityScorer::class)->score($item);
            }
        });
    }

    /*
     * Genera un slug único: el nombre en slug más el año, si lo hay, y un sufijo -2, -3… si ya existe.
     * Cuenta también los ítems borrados (el índice único los incluye).
     */
    public static function generateUniqueSlug(string $name, ?int $year = null): string
    {
        $base = static::slugBase($name, 'item');
        if ($year !== null) {
            $base .= '-'.$year;
        }

        return static::uniqueSlug($base);
    }

    /*
     * Año para el slug: el de released_at o, si no hay, attributes.year.
     * Se usa getAttribute('attributes') porque $item->attributes es la propiedad interna de Eloquent.
     */
    private static function slugYear(Item $item): ?int
    {
        if ($item->released_at !== null) {
            return (int) $item->released_at->format('Y');
        }

        $attrs = $item->getAttribute('attributes');
        $year = is_array($attrs) ? ($attrs['year'] ?? null) : null;

        return is_numeric($year) ? (int) $year : null;
    }

    /**
     * Media de 0 a 100, o null sin votos: un 0 es una media posible. vote_avg la guarda de 0 a 10 con dos decimales.
     */
    protected function ratingAvg(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->vote_count > 0 ? round($this->vote_avg * 10, 1) : null,
        );
    }

    // Filtrado y ordenamiento

    /*
     * Aplica filtros a la consulta de ítems según los parámetros proporcionados.
     * Permite filtrar por categoría (ID o slug), búsqueda por nombre o título original y exclusión de ítems votados por un usuario específico.
     * 'attributes' es el fragmento JSON que tiene que contener la columna attributes ({"genres": ["Drama"]}): con varias
     * claves se exigen todas, y la contención (@>) es lo que puede usar el índice GIN items_attributes_gin_idx.
     * Con 'discoverable' excluye además los ítems con ficha pobre (quality_score por debajo del umbral).
     */
    public function scopeApplyFilters($query, array $filters)
    {
        return $query
            ->when(! empty($filters['category_id']), fn ($q) => $q->where('category_id', $filters['category_id']))
            // El slug se resuelve antes a su id: con whereHas el planificador no conoce category_id y no puede
            // recorrer el índice (category_id, status, bayes_score) ya ordenado; un slug inexistente no devuelve nada.
            ->when(! empty($filters['category_slug']), fn ($q) => $q->whereIn('category_id', Category::where('slug', $filters['category_slug'])->pluck('id')))
            ->when(! empty($filters['search']), function ($q) use ($filters) {
                $pattern = Like::contains($filters['search']);
                $q->where(fn ($sub) => $sub->where('name', 'ilike', $pattern)
                    ->orWhere('original_title', 'ilike', $pattern));
            })
            ->when(! empty($filters['attributes']), fn ($q) => $q->whereJsonContains('attributes', $filters['attributes']))
            ->when(! empty($filters['exclude_voted_by']), fn ($q) => $q->whereDoesntHave('votes', fn ($v) => $v->where('user_id', $filters['exclude_voted_by'])))
            ->when(! empty($filters['discoverable']), fn ($q) => $q->discoverable());
    }

    /*
     * Para ordenar la consulta de ítems según los parámetros proporcionados.
     * Permite ordenar por fecha de creación, nombre, puntuación bayesiana o de forma aleatoria.
     */
    public function scopeApplySorting($query, string $sortBy = 'vote_avg', string $sortOrder = 'desc')
    {
        return match ($sortBy) {
            'recent' => $query->orderBy('created_at', $sortOrder)->orderBy('id', 'desc'),
            'name' => $query->orderBy('name', $sortOrder)->orderBy('id', 'asc'),
            'random' => $query->inRandomOrder(),
            // 'vote_avg' (destacados y "Mejor valorados") ordena por la puntuación bayesiana; el parámetro no cambia.
            default => $query->orderBy('bayes_score', $sortOrder)->orderBy('vote_count', $sortOrder)->orderBy('id', 'desc'),
        };
    }

    /*
     * Aplica filtros específicos para el panel de administración.
     * Permite filtrar por estado, categoría, creador y búsqueda por nombre o título original.
     */
    public function scopeAdminApplyFilters($query, array $filters)
    {
        return $query
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['category_id']), fn ($q) => $q->where('category_id', $filters['category_id']))
            ->when(! empty($filters['creator_id']), fn ($q) => $q->where('creator_id', $filters['creator_id']))
            ->when(! empty($filters['search']), function ($q) use ($filters) {
                $pattern = Like::contains($filters['search']);
                $q->where(fn ($sub) => $sub->where('name', 'ilike', $pattern)
                    ->orWhere('original_title', 'ilike', $pattern));
            });
    }

    /*
     * Aplica ordenamientos específicos para el panel de administración.
     * Permite ordenar por fecha de creación, nombre o estado.
     */
    public function scopeAdminApplySorting($query, string $sortBy = 'created_at', string $sortDirection = 'desc')
    {
        $direction = strtolower($sortDirection) === 'asc' ? 'asc' : 'desc';

        match ($sortBy) {
            'name' => $query->orderBy('name', $direction),
            'status' => $query->orderByRaw(
                "CASE WHEN status = 'active' THEN 0 ELSE 1 END {$direction}"
            ),
            default => $query->orderBy('created_at', $direction),
        };

        if ($sortBy !== 'created_at') {
            $query->orderByDesc('created_at');
        }

        return $query->orderBy('id');
    }

    // Relaciones

    /*
     * Relación de pertenencia con el modelo User, representando al creador del ítem.
     * Permite acceder a los detalles del usuario que creó el ítem.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    /*
     * Relación de pertenencia con el modelo Category, representando la categoría a la que pertenece el ítem.
     * Permite acceder a los detalles de la categoría asociada al ítem.
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /*
     * Relación uno a muchos con el modelo Vote, representando los votos asociados al ítem.
     * Permite acceder a todos los votos realizados sobre el ítem.
     */
    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    /*
     * Relación uno a uno con el modelo Vote, representando el voto específico de un usuario sobre el ítem.
     * Permite acceder al voto realizado por un usuario específico sobre el ítem.
     */
    public function userVote(): HasOne
    {
        return $this->hasOne(Vote::class);
    }

    /*
     * Relación uno a muchos con el modelo ItemComment, representando los comentarios asociados al ítem.
     * Permite acceder a todos los comentarios realizados sobre el ítem.
     */
    public function comments(): HasMany
    {
        return $this->hasMany(ItemComment::class);
    }

    /*
     * Fuentes externas del ítem (TMDB, Wikidata…).
     */
    public function sources(): HasMany
    {
        return $this->hasMany(ItemSource::class);
    }

    /*
     * Scope para filtrar ítems activos.
     * Permite obtener solo los ítems que están en estado activo.
     */
    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    /*
     * Ítems que se pueden mostrar en la parte pública: activos y de una categoría activa.
     * Los borrados ya quedan fuera por SoftDeletes, y uno sin categoría tampoco se muestra.
     */
    public function scopeVisible($query)
    {
        return $query->active()->whereHas('category', fn ($category) => $category->active());
    }

    /*
     * Scope para filtrar los ítems con ficha suficientemente completa.
     * Excluye los que tienen quality_score por debajo de config('catalog.min_quality_for_discovery').
     */
    public function scopeDiscoverable($query)
    {
        return $query->where('quality_score', '>=', (int) config('catalog.min_quality_for_discovery', 40));
    }
}
