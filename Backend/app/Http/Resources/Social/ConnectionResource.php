<?php

namespace App\Http\Resources\Social;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una conexión del usuario (GET /api/connections).
 *
 * @mixin User
 */
class ConnectionResource extends JsonResource
{
    /**
     * @param  User  $resource  La otra persona, de ConnectionService::connectedTo().
     * @param  int|null  $percentage  null si no comparten títulos suficientes.
     */
    public function __construct(User $resource, private readonly ?int $percentage)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->username,
            // Para el enlace al perfil: null si no es público.
            'username' => $this->publicUsername(),
            'avatar' => $this->profile->avatar,
            'percentage' => $this->percentage,
            'connected_at' => $this->connected_at->toIso8601String(),
        ];
    }
}
