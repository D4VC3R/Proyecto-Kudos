<?php

namespace App\Models;

use App\Models\Concerns\HasUniqueSlug;
use App\Services\Items\ItemQualityScorer;
use App\Support\Like;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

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
        'gallery',
        'trailer',
        'landmarks',
        'watch_providers',
        'watch_providers_synced_at',
        'climate',
        'climate_synced_at',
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
        'gallery' => 'array',
        'trailer' => 'array',
        'landmarks' => 'array',
        'watch_providers' => 'array',
        'watch_providers_synced_at' => 'datetime',
        'climate' => 'array',
        'climate_synced_at' => 'datetime',
        'vote_avg' => 'float',
        'vote_count' => 'integer',
        'bayes_score' => 'float',
        'quality_score' => 'integer',
        'attributes' => 'array',
        'released_at' => 'date',
        'last_synced_at' => 'datetime',
        'popularity' => 'float',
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
                $item->setAttribute('slug', static::generateUniqueSlug((string) $item->name, $item->releaseYear()));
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
     * Año del título: el de released_at o, si no hay, attributes.year.
     * Se usa getAttribute('attributes') porque $this->attributes es la propiedad interna de Eloquent.
     */
    public function releaseYear(): ?int
    {
        if ($this->released_at !== null) {
            return (int) $this->released_at->format('Y');
        }

        $attrs = $this->getAttribute('attributes');
        $year = is_array($attrs) ? ($attrs['year'] ?? null) : null;

        return is_numeric($year) ? (int) $year : null;
    }

    /** Carpeta de las imágenes del ítem en el disco público. */
    public function imagesDirectory(): string
    {
        return 'items/'.($this->category()->value('slug') ?? 'general').'/'.$this->id;
    }

    /**
     * Archivos de estas imágenes que son del propio ítem, los únicos que se pueden borrar con él: los de semillas o
     * propuestas están en otras carpetas.
     *
     * @param  list<array<string, mixed>>  $images
     * @return list<string>
     */
    public function ownImagePaths(array $images): array
    {
        $directory = $this->imagesDirectory().'/';

        return collect($images)->pluck('variants')->flatten()
            ->filter(fn ($path) => is_string($path) && str_starts_with($path, $directory))
            ->values()->all();
    }

    /**
     * Media de 0 a 100, o null sin votos: un 0 es una media posible, y vote_avg también vale 0 sin votos.
     */
    protected function ratingAvg(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->vote_count > 0 ? $this->vote_avg : null,
        );
    }

    /*
     * 'attributes' es el fragmento JSON que tiene que contener la columna attributes ({"genres": ["Drama"]}): con varias
     * claves se exigen todas, y la contención (@>) es lo que puede usar el índice GIN items_attributes_gin_idx.
     */
    public function scopeApplyFilters($query, array $filters)
    {
        return $query
            ->when(! empty($filters['category_id']), fn ($q) => $q->where('category_id', $filters['category_id']))
            // El slug se resuelve antes a su id: con whereHas el planificador no conoce category_id y no puede
            // recorrer el índice (category_id, status, bayes_score) ya ordenado; un slug inexistente no devuelve nada.
            ->when(! empty($filters['category_slug']), fn ($q) => $q->whereIn('category_id', Category::where('slug', $filters['category_slug'])->pluck('id')))
            ->when(! empty($filters['search']), fn ($q) => $q->search($filters['search']))
            ->when(! empty($filters['attributes']), fn ($q) => $q->whereJsonContains('attributes', $filters['attributes']))
            ->when(! empty($filters['watch_providers']), fn ($q) => $q->onWatchProviders($filters['watch_providers']))
            ->when(! empty($filters['exclude_voted_by']), fn ($q) => $q->whereDoesntHave('votes', fn ($v) => $v->where('user_id', $filters['exclude_voted_by'])))
            ->when(! empty($filters['discoverable']), fn ($q) => $q->discoverable());
    }

    /**
     * Ítems que están, por suscripción o gratis, en alguna de las plataformas.
     *
     * @param  array<int, int|string>  $providerIds
     */
    public function scopeOnWatchProviders($query, array $providerIds)
    {
        // Los ids van juntos dentro del filtro: así cada lista se recorre una vez, y no una por plataforma.
        $isChosen = implode(' || ', array_map(fn (int|string $id) => sprintf('@ == %d', $id), $providerIds));

        return $query->whereRaw('watch_providers @@ CAST(? AS jsonpath)', [
            "exists(\$.subscription[*].id ? ({$isChosen})) || exists(\$.free[*].id ? ({$isChosen}))",
        ]);
    }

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

    public function scopeAdminApplyFilters($query, array $filters)
    {
        return $query
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['category_id']), fn ($q) => $q->where('category_id', $filters['category_id']))
            ->when(! empty($filters['creator_id']), fn ($q) => $q->where('creator_id', $filters['creator_id']))
            ->when(! empty($filters['search']), fn ($q) => $q->search($filters['search']));
    }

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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    /** El voto de una sola persona: hay que limitarla al cargarla (scopeWithUserVote). */
    public function userVote(): HasOne
    {
        return $this->hasOne(Vote::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ItemComment::class);
    }

    /** Fuentes externas del ítem (TMDB, Wikidata…). */
    public function sources(): HasMany
    {
        return $this->hasMany(ItemSource::class);
    }

    /** Quién la dirige, la crea o actúa en ella. */
    public function credits(): HasMany
    {
        return $this->hasMany(ItemCredit::class);
    }

    /** El voto de quien mira. Sin sesión no se carga y los recursos omiten `user_vote`. */
    public function scopeWithUserVote($query, ?User $viewer)
    {
        return $query->when($viewer, fn ($items) => $items->with(['userVote' => fn ($vote) => $vote->where('user_id', $viewer->id)]));
    }

    /** Por el nombre o el título original. */
    public function scopeSearch($query, string $text)
    {
        $pattern = Like::contains($text);

        return $query->where(fn ($item) => $item->where('name', 'ilike', $pattern)->orWhere('original_title', 'ilike', $pattern));
    }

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

    /** Los de ficha suficientemente completa (quality_score). */
    public function scopeDiscoverable($query)
    {
        return $query->where('quality_score', '>=', config('catalog.min_quality_for_discovery'));
    }
}
