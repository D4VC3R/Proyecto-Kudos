<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Respuesta del registro: los datos básicos de la cuenta nueva, si tiene que verificar el correo y su código de
 * recuperación, que no se puede volver a consultar.
 */
class RegisteredUserResource extends JsonResource
{
    public function __construct(User $resource, private readonly string $recoveryCode)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'user' => [
                'id' => $this->id,
                'name' => $this->username,
                'username' => $this->username,
            ],
            // El frontend decide con esto si muestra "revisa tu correo" o manda directamente al login.
            'requires_email_verification' => ! $this->resource->hasVerifiedEmail(),
            'recovery_code' => $this->recoveryCode,
        ];
    }
}
