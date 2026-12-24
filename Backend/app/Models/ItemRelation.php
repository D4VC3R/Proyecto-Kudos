<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Relación de un ítem con una entidad de Wikidata, esté o no en el catálogo: guardar el QID y no el ítem de destino hace
 * que la relación aparezca sola cuando ese ítem se importa. Dos ítems son de la misma saga si comparten el QID.
 */
class ItemRelation extends Model
{
    public const TYPE_SET_IN = 'set_in';

    public const TYPE_BASED_ON = 'based_on';

    public const TYPE_INSPIRED_BY = 'inspired_by';

    public const TYPE_SAGA = 'saga';

    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = null;
}
