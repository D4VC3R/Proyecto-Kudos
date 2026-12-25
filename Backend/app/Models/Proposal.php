<?php

namespace App\Models;

use App\Support\Like;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/*
 * Representa una propuesta de ítem realizada por un usuario.
 * Cada propuesta tiene un estado (pendiente, aceptada, rechazada, cambios solicitados) y puede ser revisada por un administrador.
 * Proporciona relaciones con el creador de la propuesta, la categoría a la que pertenece y el revisor que la evaluó.
 */
class Proposal extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CHANGES_REQUESTED = 'changes_requested';

    /** Estados en los que el autor aún puede cambiarla o borrarla. */
    public const OPEN_STATUSES = [self::STATUS_PENDING, self::STATUS_CHANGES_REQUESTED];

    /** Lo que muestra ProposalResource de la propuesta completa. */
    public const DETAIL_RELATIONS = ['creator:id,username', 'category:id,name,slug', 'reviewer:id,username'];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
    ];

    protected $fillable = [
        'name',
        'description',
        'images',
        'status',
        'creator_id',
        'category_id',
        'reviewed_by',
        'reviewed_at',
        'admin_notes',
    ];

    protected $casts = [
        'images' => 'array',
        'reviewed_at' => 'datetime',
    ];

    public function scopeAdminApplyFilters($query, array $filters)
    {
        return $query
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['creator_id']), fn ($q) => $q->where('creator_id', $filters['creator_id']))
            ->when(! empty($filters['reviewed_by']), fn ($q) => $q->where('reviewed_by', $filters['reviewed_by']))
            ->when(! empty($filters['category_id']), fn ($q) => $q->where('category_id', $filters['category_id']))
            ->when(! empty($filters['search']), function ($q) use ($filters) {
                $pattern = Like::contains($filters['search']);
                $q->where(fn ($sub) => $sub->where('name', 'ilike', $pattern)
                    ->orWhere('description', 'ilike', $pattern));
            });
    }

    /**
     * Archivos de sus imágenes que guarda ProcessProposalImagesJob, los únicos que se borran: nunca los de un ítem.
     *
     * @return list<string>
     */
    public function ownImagePaths(): array
    {
        return collect($this->images)->pluck('variants')->flatten()
            ->filter(fn ($path) => is_string($path) && str_starts_with($path, 'proposals/'))
            ->values()->all();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** El título que se creó al aceptarla. */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
