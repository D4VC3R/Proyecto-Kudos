<?php

namespace App\Http\Resources\Social;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * Persona de la lista de bloqueadas. Requiere `profile` cargado y el pivot de User::blockedUsers().
 *
 * @mixin User
 */
class BlockedUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->username,
            'avatar' => $this->profile?->avatar,
            'blocked_at' => Carbon::parse($this->pivot->created_at)->toIso8601String(),
        ];
    }
}
