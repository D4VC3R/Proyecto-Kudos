<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Resource para representar la tarjeta de perfil en el header de la aplicación.
 * Incluye el ID, nombre, avatar, total de kudos y posición en el ranking.
 * La posición la calcula el controlador con UserRankingService::rankOf(), con el mismo desempate que el ranking.
 * Hereda de MeResource los campos de identidad (verificación del correo y rol, mismo formato que el login).
 */
class MinimalProfileResource extends MeResource
{
    public function __construct(User $resource, private readonly int $rankingPosition)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            ...$this->identity(),
            'avatar' => $this->profile?->avatar ?? null,
            'ranking_position' => $this->rankingPosition,
        ];
    }
}
