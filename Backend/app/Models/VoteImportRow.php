<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Valoración leída del archivo de una importación, con el título de Kudos (item_id) o de la fuente externa
 * (category y external_id) que le corresponde. `rating` conserva la escala del archivo: se convierte al guardar el voto.
 */
class VoteImportRow extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_FOUND = 'found';

    public const STATUS_DOUBTFUL = 'doubtful';

    public const STATUS_NOT_FOUND = 'not_found';

    public const STATUS_ALREADY_RATED = 'already_rated';

    public const STATUS_IMPORTED = 'imported';

    /** Encontrada pero sin importar: título retirado, por encima del máximo de títulos nuevos o que la fuente no ha servido. */
    public const STATUS_NOT_IMPORTED = 'not_imported';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_FOUND,
        self::STATUS_DOUBTFUL,
        self::STATUS_NOT_FOUND,
        self::STATUS_ALREADY_RATED,
        self::STATUS_IMPORTED,
        self::STATUS_NOT_IMPORTED,
    ];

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
    ];

    protected $casts = [
        'rating' => 'float',
        'candidates' => 'array',
    ];
}
