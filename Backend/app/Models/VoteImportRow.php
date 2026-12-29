<?php

namespace App\Models;

use App\Support\Like;
use App\Support\SearchText;
use App\Support\TextMatch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Valoración leída del archivo de una importación, con el título de Kudos (item_id) o de la fuente externa
 * (category y external_id) que le corresponde y, en `match`, cómo se llama. `rating` conserva la escala del archivo: se
 * convierte al guardar el voto.
 */
class VoteImportRow extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_FOUND = 'found';

    /** Encontrada, pero la persona la ha desmarcado. */
    public const STATUS_DISCARDED = 'discarded';

    public const STATUS_DOUBTFUL = 'doubtful';

    public const STATUS_NOT_FOUND = 'not_found';

    public const STATUS_ALREADY_RATED = 'already_rated';

    public const STATUS_IMPORTED = 'imported';

    /** Encontrada pero sin importar: título retirado, por encima del máximo de títulos nuevos o que la fuente no ha servido. */
    public const STATUS_NOT_IMPORTED = 'not_imported';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_FOUND,
        self::STATUS_DISCARDED,
        self::STATUS_DOUBTFUL,
        self::STATUS_NOT_FOUND,
        self::STATUS_ALREADY_RATED,
        self::STATUS_IMPORTED,
        self::STATUS_NOT_IMPORTED,
    ];

    /** Las que se pueden marcar y desmarcar antes de confirmar. */
    public const SELECTABLE_STATUSES = [self::STATUS_FOUND, self::STATUS_DISCARDED];

    public $timestamps = false;

    protected $attributes = [
        'status' => self::STATUS_PENDING,
    ];

    protected $fillable = [
        'vote_import_id',
        'position',
        'title',
        'year',
        'category',
        'imdb_id',
        'rating',
        'status',
        'item_id',
        'external_id',
        'candidates',
        'match',
    ];

    protected $casts = [
        'rating' => 'float',
        'candidates' => 'array',
        'match' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (VoteImportRow $row) {
            $row->search_text = SearchText::index($row->title, $row->match['name'] ?? null);
        });
    }

    public function voteImport(): BelongsTo
    {
        return $this->belongsTo(VoteImport::class);
    }

    /** La nota con la que se guarda el voto, sobre 100. null si va a la wishlist. */
    public function savedRating(): ?int
    {
        return $this->rating === null ? null : (int) round($this->rating * 100 / $this->voteImport->scale);
    }

    /** Por categoría y por título, el del archivo o el encontrado. */
    public function scopeFilter($query, ?string $category, ?string $search)
    {
        return $query
            ->when($category !== null, fn ($rows) => $rows->where('category', $category))
            ->when($search !== null, function ($rows) use ($search) {
                $match = new TextMatch('search_text', $search);

                // Las filas se insertan en bloque sin search_text, y las que nacen `not_found` no lo tienen nunca.
                $rows->where(fn ($row) => $row->where('title', 'ilike', Like::contains($search))
                    ->when(! $match->isEmpty(), fn ($q) => $q->orWhereRaw(...$match->condition())));
            });
    }
}
