<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Importación de las valoraciones de otro servicio. Pasa por matching (se buscan los títulos), ready (espera
 * a que la persona confirme) e importing (se guardan los votos), y acaba en completed, failed, cancelled o expired.
 * Al acabar se borran las filas y solo queda `summary` con los recuentos.
 */
class VoteImport extends Model
{
    use HasUuids;

    public const SOURCE_IMDB = 'imdb';

    public const SOURCE_LETTERBOXD = 'letterboxd';

    public const SOURCE_GENERIC = 'generic';

    public const SOURCE_TMDB = 'tmdb';

    public const STATUS_MATCHING = 'matching';

    public const STATUS_READY = 'ready';

    public const STATUS_IMPORTING = 'importing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_EXPIRED = 'expired';

    /** Los mismos estados que el índice único parcial vote_imports_active_unique. */
    public const ACTIVE_STATUSES = [self::STATUS_MATCHING, self::STATUS_READY, self::STATUS_IMPORTING];

    /** Sin confirmar: se pueden cambiar, cancelar y caducar. */
    public const UNCONFIRMED_STATUSES = [self::STATUS_MATCHING, self::STATUS_READY];

    public const SCALES = [5, 10, 100];

    protected $attributes = [
        'status' => self::STATUS_MATCHING,
        'created_items' => 0,
    ];

    protected $fillable = [
        'user_id',
        'source',
        'status',
        'scale',
        'max_rating',
        'created_items',
        'summary',
        'finished_at',
    ];

    protected $casts = [
        'max_rating' => 'float',
        'summary' => 'array',
        'finished_at' => 'datetime',
    ];

    public function rows(): HasMany
    {
        return $this->hasMany(VoteImportRow::class)->chaperone('voteImport');
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    /**
     * Recuentos del archivo y de sus filas por estado. Mientras está en curso salen de las filas; después, de `summary`.
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        $byStatus = $this->isActive()
            ? $this->rows()->toBase()->groupBy('status')->selectRaw('status, COUNT(*) AS total')->pluck('total', 'status')->all()
            : [];

        return [...array_fill_keys(VoteImportRow::STATUSES, 0), ...$this->summary, ...$byStatus];
    }

    /** Las terminadas que han guardado algo. */
    public function scopeCompletedWithTitles($query)
    {
        return $query
            ->where('status', self::STATUS_COMPLETED)
            ->where('summary->'.VoteImportRow::STATUS_IMPORTED, '!=', '0');
    }

    /**
     * Si es la primera importación terminada que ha guardado algo.
     */
    public function isFirstCompleted(): bool
    {
        $completed = self::query()->where('user_id', $this->user_id)->completedWithTitles()->pluck('id');

        return $completed->all() === [$this->id];
    }

    /**
     * Títulos encontrados que todavía no están en Kudos. Con la importación cerrada es 0: ya no hay filas.
     */
    public function newItemsCount(): int
    {
        return $this->isActive()
            ? $this->rows()->where('status', VoteImportRow::STATUS_FOUND)->whereNull('item_id')->distinct()->count('external_id')
            : 0;
    }

    /**
     * Cierra la importación si está en uno de los estados indicados: guarda los recuentos y borra las filas.
     * Devuelve false si no lo está.
     *
     * @param  list<string>  $from
     */
    public function finish(string $status, array $from = self::ACTIVE_STATUSES): bool
    {
        return DB::transaction(function () use ($status, $from) {
            $import = self::query()->lockForUpdate()->find($this->id);

            if ($import === null || ! in_array($import->status, $from, true)) {
                return false;
            }

            $import->update(['summary' => $import->counts(), 'status' => $status, 'finished_at' => now()]);
            $import->rows()->delete();
            $this->refresh();

            return true;
        });
    }
}
