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

    public const REASON_WISHLIST_RATED = 'wishlist_item_rated';

    public const REASON_CATEGORY = 'first_rating_in_category';

    public const REASON_MILESTONE = 'rating_milestone';

    public const REASON_REVIEW = 'review_written';

    public const REASON_IMPORT = 'first_import_completed';

    public const REASON_PROFILE = 'profile_completed';

    public const REASON_LIST_PUBLISHED = 'list_published';

    public const REASON_LIST_LIKED = 'list_liked';

    public const REASON_CONNECTION = 'connection_made';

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
