<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KudosTransaction extends Model
{
    use HasUuids;

    // Se guardan en reason y dentro de action_key: cambiar un valor volvería a dar kudos ya dados.
    public const REASON_VOTE = 'vote_first_time_item';

    public const REASON_PROPOSAL = 'proposal_accepted';

    public const REASON_DAILY_LOGIN = 'daily_login_streak';

    protected $fillable = [
        'user_id',
        'kudos_amount',
        'reason',
        'action_key',
        'reference_type',
        'reference_id',
    ];

    protected $casts = [
        'kudos_amount' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
