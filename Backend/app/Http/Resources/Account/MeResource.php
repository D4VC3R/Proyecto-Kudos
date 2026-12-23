<?php

namespace App\Http\Resources\Account;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * El usuario de la sesión tal y como lo recibe el frontend al iniciar sesión.
 * La cabecera (MinimalProfileResource) repite los campos de identidad y el frontend los fusiona en la sesión
 * al arrancar, porque el usuario guardado en el login no se refresca solo.
 */
class MeResource extends JsonResource
{
    /**
     * Campos de identidad que comparten el login y la cabecera.
     */
    protected function identity(): array
    {
        $isAdmin = $this->resource->hasRole('admin');

        return [
            'id' => $this->id,
            'name' => $this->username,
            'username' => $this->username,
            // Para la web anterior, que puede seguir abierta en una pestaña: sin fecha, bloquea la cuenta.
            'email_verified_at' => $this->email_verified_at,
            'total_kudos' => $this->total_kudos,
            'role' => $isAdmin ? 'admin' : 'user',
            'is_admin' => $isAdmin,
            // El perfil se lo recuerda a las cuentas que no lo tienen.
            'has_recovery_code' => $this->recovery_code_hash !== null,
        ];
    }

    public function toArray(Request $request): array
    {
        return [
            ...$this->identity(),
            'email' => $this->email,
            'creations_accepted' => $this->creations_accepted,
            'login_streak_count' => $this->login_streak_count,
            'last_login_streak_date' => $this->last_login_streak_date,
            // El frontend decide con él si muestra el onboarding.
            'interests' => $this->profile?->interests ?? [],
        ];
    }
}
