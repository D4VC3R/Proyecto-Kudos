<?php

namespace App\Http\Resources\Social;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Curiosidad de un usuario (UserCuriositiesService::all()), con `blocked`: si hay un bloqueo entre esa persona y quien mira.
 */
class UserCuriosityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $this->resource['user'];

        return [
            /** @var string */
            'key' => $this->resource['key'],
            /** @var int|float */
            'value' => $this->resource['value'],
            /** @var string */
            'unit' => $this->resource['unit'],
            /** @var array{id: string, name: string, slug: string, icon: string|null}|null */
            'category' => $this->resource['category']?->only(['id', 'name', 'slug', 'icon']),
            /** @var array{id: string, name: string, username: string|null, avatar: string|null} */
            'user' => [
                'id' => $user->id,
                'name' => $user->username,
                // Para el enlace al perfil, como en el ranking.
                'username' => $this->resource['blocked'] ? null : $user->publicUsername(),
                'avatar' => $user->profile?->avatar,
            ],
        ];
    }
}
