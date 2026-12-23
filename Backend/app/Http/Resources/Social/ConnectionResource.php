<?php

namespace App\Http\Resources\Social;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Una conexión del usuario (GET /api/connections).
 *
 * @mixin User
 */
class ConnectionResource extends PersonResource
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
            ...parent::toArray($request),
            'percentage' => $this->percentage,
            'connected_at' => $this->connected_at->toIso8601String(),
        ];
    }
}
