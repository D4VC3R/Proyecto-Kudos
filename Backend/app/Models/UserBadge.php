<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Insignia ganada. Solo la escribe BadgeService; su nombre, descripción y objetivo están en `kudos.badges`.
 */
class UserBadge extends Model
{
    // Se guardan en badge: cambiar un valor dejaría sin nombre las ya ganadas.
    public const ALL_ROUNDER = 'all_rounder';

    public const GLOBETROTTER = 'globetrotter';

    public const FINE_PEN = 'fine_pen';

    public const CURATOR = 'curator';

    public const TREASURE_HUNTER = 'treasure_hunter';

    public const PROMISE_KEPT = 'promise_kept';

    public const SOULMATE = 'soulmate';

    public const CONSTANT = 'constant';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [
        'badge',
    ];

    protected $casts = [
        'earned_at' => 'datetime',
    ];
}
