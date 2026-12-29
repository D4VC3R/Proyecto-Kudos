<?php

namespace App\Models;

use App\Models\Concerns\HasUniqueSlug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Lista de ítems (tabla `lists`; `List` es palabra reservada de PHP).
 * Hay listas editoriales (creadas por el admin y mostradas en la portada); los usuarios crean
 * también las suyas (privadas por defecto) y pueden darles "me gusta".
 */
class UserList extends Model
{
    use HasFactory, HasUniqueSlug, HasUuids, SoftDeletes;

    public const VISIBILITY_PUBLIC = 'public';

    public const VISIBILITY_UNLISTED = 'unlisted';

    public const VISIBILITY_PRIVATE = 'private';

    public const VISIBILITIES = [self::VISIBILITY_PUBLIC, self::VISIBILITY_UNLISTED, self::VISIBILITY_PRIVATE];

    /** Relaciones que necesita `UserListResource` para mostrar al autor. */
    public const AUTHOR_RELATIONS = ['user:id,username', 'user.'.User::PUBLIC_CARD];

    protected $table = 'lists';

    protected $attributes = [
        'visibility' => self::VISIBILITY_PRIVATE,
        'is_ranked' => false,
        'is_editorial' => false,
        'items_count' => 0,
        'likes_count' => 0,
    ];

    protected $fillable = [
        'user_id',
        'title',
        'slug',
        'description',
        'visibility',
        'is_ranked',
        'is_editorial',
        'cover_item_id',
        'items_count',
    ];

    protected $casts = [
        'is_ranked' => 'boolean',
        'is_editorial' => 'boolean',
        'items_count' => 'integer',
        'likes_count' => 'integer',
        'hidden_by_moderation_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // El slug se fija al crear y no cambia al editar el título (URLs estables, igual que en Item).
        static::creating(function (UserList $list) {
            if (empty($list->slug)) {
                $list->slug = static::generateUniqueSlug((string) $list->title);
            }
        });

        // Solo la primera vez: ocultarla y volver a publicarla no la convierte en nueva para quien sigue a su autor.
        static::saving(function (UserList $list) {
            if ($list->isDirty('visibility') && $list->visibility === self::VISIBILITY_PUBLIC) {
                $list->published_at ??= now();
            }
        });
    }

    /**
     * Genera un slug único: el título en slug y un sufijo -2, -3… si ya existe.
     * Cuenta también las listas borradas (el índice único las incluye).
     */
    public static function generateUniqueSlug(string $title): string
    {
        return static::uniqueSlug(static::slugBase($title, 'lista'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Usuarios a los que les gusta la lista (tabla `list_likes`, sin marcas de tiempo de Eloquent).
     */
    public function likes(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'list_likes', 'list_id', 'user_id');
    }

    /**
     * Indica si la moderación ocultó la lista: el dueño no puede volver a publicarla.
     */
    public function isHiddenByModeration(): bool
    {
        return $this->hidden_by_moderation_at !== null;
    }

    /**
     * Entradas de la lista en orden de posición.
     */
    public function listItems(): HasMany
    {
        return $this->hasMany(ListItem::class, 'list_id')->orderBy('position');
    }

    public function visibleListItems(): HasMany
    {
        return $this->listItems()->visible();
    }

    /**
     * Carga todas las entradas, también las de ítems inactivos o borrados: quien edita la lista tiene que poder
     * quitarlas, y el reordenado las espera todas.
     */
    public function loadEntries(): static
    {
        return $this->load(['listItems.item' => fn ($item) => $item->withTrashed()->with('category')]);
    }

    public function scopeEditorial(Builder $query): Builder
    {
        return $query->where('is_editorial', true);
    }

    /** Las que crea cada persona, frente a las editoriales. */
    public function scopePersonal(Builder $query): Builder
    {
        return $query->where('is_editorial', false);
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('visibility', self::VISIBILITY_PUBLIC);
    }

    /**
     * Carga las primeras entradas visibles por posición, con su ítem y su categoría: lo que pinta el collage
     * de las tarjetas de lista. El límite se aplica por lista en una sola consulta, no en una por lista.
     */
    public function scopeWithPreviewItems(Builder $query): Builder
    {
        return $query->with(['listItems' => fn ($entries) => $entries
            ->visible()
            ->with('item.category')
            ->limit(config('kudos.lists.preview_items'))]);
    }
}
