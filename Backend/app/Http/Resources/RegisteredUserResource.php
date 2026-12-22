<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Respuesta del registro: los datos básicos de la cuenta nueva y si tiene que verificar el correo.
 */
class RegisteredUserResource extends JsonResource
{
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
        ];
    }
}
