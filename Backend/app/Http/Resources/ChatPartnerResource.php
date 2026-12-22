<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * La otra persona de una conversación, con los mismos datos que en «Conexiones». Si borró su cuenta (Conversation::partnerOf()),
 * solo queda el nombre «Cuenta borrada», y que `id` sea null dice que la conversación es de solo lectura.
 *
 * @mixin User
 */
class ChatPartnerResource extends JsonResource
{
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
            'avatar' => $this->profile?->avatar,
        ];
    }
}
