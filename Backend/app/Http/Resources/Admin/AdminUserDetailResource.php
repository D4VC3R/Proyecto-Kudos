<?php

namespace App\Http\Resources\Admin;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Ficha de un usuario en el panel de administración.
 *
 * @mixin User
 */
class AdminUserDetailResource extends AdminUserListResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'banned_at' => $this->banned_at?->toIso8601String(),
            'ban_reason' => $this->ban_reason,
            'total_kudos' => $this->total_kudos,
            'creations_accepted' => $this->creations_accepted,
            'proposals_count' => $this->proposals_count,
            'votes_count' => $this->votes_count,
            'comments_count' => $this->comments_count,
            'items_count' => $this->items_count,
            'reviewed_proposals_count' => $this->reviewed_proposals_count,
            'sessions_count' => $this->activeSessionsCount(),
            'profile' => [
                'city' => $this->profile?->city,
                'birthdate' => $this->profile?->birthdate?->format('Y-m-d'),
            ],
        ];
    }
}
