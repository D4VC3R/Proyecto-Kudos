<?php

namespace App\Http\Resources\Account;

use App\Models\UserBadge;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin UserBadge
 */
class BadgeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $badge = config("kudos.badges.{$this->badge}");

        return [
            'key' => $this->badge,
            'name' => $badge['name'],
            'description' => str_replace(':goal', (string) $badge['goal'], $badge['description']),
            // Null si aún no la tiene: solo pasa en el perfil propio.
            'earned_at' => $this->earned_at?->toIso8601String(),
        ];
    }
}
