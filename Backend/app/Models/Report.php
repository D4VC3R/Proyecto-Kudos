<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Reporte de un contenido (comentario, lista, perfil o mensaje privado) hecho por un usuario (DSA).
 * De un mensaje, la administración solo ve `message_copy`: ese mensaje y los de alrededor tal como estaban al reportarlo.
 */
class Report extends Model
{
    use HasFactory, HasUuids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUS_DISMISSED = 'dismissed';

    public const ACTION_HIDE = 'hide';

    public const ACTION_DELETE = 'delete';

    public const ACTION_DISMISS = 'dismiss';

    public const ACTIONS = [self::ACTION_HIDE, self::ACTION_DELETE, self::ACTION_DISMISS];

    public const REASON_LABELS = [
        'spam' => 'Spam o publicidad',
        'odio' => 'Discurso de odio',
        'acoso' => 'Acoso',
        'ilegal' => 'Contenido ilegal',
        'spoiler' => 'Spoiler sin avisar',
        'otro' => 'Otro motivo',
    ];

    public const REPORTABLE_TYPES = ['comment', 'list', 'user', 'message'];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
    ];

    protected $fillable = [
        'reporter_id',
        'reportable_type',
        'reportable_id',
        'reason',
        'details',
        'message_author_id',
        'message_copy',
        'status',
        'resolved_by',
        'resolution_note',
        'resolved_at',
    ];

    protected $casts = [
        'resolved_at' => 'datetime',
        'message_copy' => 'array',
    ];

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function messageAuthor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'message_author_id');
    }

    public function reportable(): MorphTo
    {
        return $this->morphTo();
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    /**
     * Carga lo que necesita AdminReportResource (incluye los contenidos con borrado suave).
     */
    public function scopeWithAdminRelations(Builder $query): Builder
    {
        return $query->with([
            'reporter:id,username',
            'resolver:id,username',
            'messageAuthor:id,username',
            'reportable' => fn (MorphTo $morphTo) => $morphTo->constrain([
                ItemComment::class => fn (Builder $q) => $q->withTrashed()->with(['user:id,username', 'item:id,category_id', 'item.category:id,slug']),
                UserList::class => fn (Builder $q) => $q->withTrashed()->with('user:id,username'),
                User::class => fn (Builder $q) => $q->with('profile:id,user_id,biography,is_public'),
                // Solo si sigue existiendo: el texto sale de la copia.
                Message::class => fn (Builder $q) => $q->select('id'),
            ]),
        ]);
    }

    /**
     * Id del autor de un contenido reportable (el propio usuario si se reporta un perfil).
     */
    public static function authorIdOf(Model $reportable): ?string
    {
        return match (true) {
            $reportable instanceof ItemComment, $reportable instanceof UserList => $reportable->user_id,
            $reportable instanceof User => $reportable->id,
            $reportable instanceof Message => $reportable->sender_id,
            default => null,
        };
    }

    public function reasonLabel(): string
    {
        return self::REASON_LABELS[$this->reason] ?? $this->reason;
    }
}
