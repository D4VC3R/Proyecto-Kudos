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

    public const STATUS_MATCHING = 'matching';

    public const STATUS_READY = 'ready';

    public const STATUS_IMPORTING = 'importing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_EXPIRED = 'expired';

    /** Los mismos estados que el índice único parcial vote_imports_active_unique. */
    public const ACTIVE_STATUSES = [self::STATUS_MATCHING, self::STATUS_READY, self::STATUS_IMPORTING];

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
        return $this->hasMany(VoteImportRow::class);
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

    /**
     * Títulos encontrados que todavía no están en Kudos. Con la importación cerrada ya no hay filas y es 0.
     */
    public function newItemsCount(): int
    {
        return $this->rows()->where('status', VoteImportRow::STATUS_FOUND)->whereNull('item_id')->distinct()->count('external_id');
    }

    /**
     * Cierra la importación si sigue en curso: guarda los recuentos y borra las filas. Devuelve false si ya estaba cerrada.
     */
    public function finish(string $status): bool
    {
        return DB::transaction(function () use ($status) {
            $import = self::query()->lockForUpdate()->find($this->id);

            if ($import === null || ! $import->isActive()) {
                return false;
            }

            $import->update(['summary' => $import->counts(), 'status' => $status, 'finished_at' => now()]);
            $import->rows()->delete();
            $this->refresh();

            return true;
        });
    }
}
