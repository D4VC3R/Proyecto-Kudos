<?php

namespace App\Http\Resources\Account;

use App\Models\Profile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource para representar el perfil completo de un usuario.
 * Incluye información detallada del perfil, como avatar, biografía, enlaces sociales, ciudad, fecha de nacimiento, intereses (slugs de categoría),
 * `username`, `email`, `is_public`, `show_dna`, `soulmates_enabled`, `wishlist_matches_enabled` y `ratings_visible_to_connections`. Solo se devuelve a su dueño: el perfil público es otro Resource.
 * Se utiliza en la vista de perfil para mostrar toda la información relevante del usuario en una sola respuesta.
 *
 * @mixin Profile
 */
class ProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $this->loadMissing('user:id,username,email,total_kudos,creations_accepted');

        return [
            'id' => $this->id,
            'avatar' => $this->avatar,
            'biography' => $this->biography,
            'social_links' => $this->social_links,
            'city' => $this->city,
            'birthdate' => $this->birthdate ? $this->birthdate->format('Y-m-d') : null,
            'interests' => $this->interests ?? [],
            'total_kudos' => $this->user?->total_kudos ?? 0,
            'creations_accepted' => $this->user?->creations_accepted ?? 0,
            // El nombre de usuario y el correo viven en users.
            'username' => $this->user?->username,
            'email' => $this->user?->email,
            'is_public' => (bool) $this->is_public,
            'show_dna' => (bool) $this->show_dna,
            'soulmates_enabled' => (bool) $this->soulmates_enabled,
            'wishlist_matches_enabled' => (bool) $this->wishlist_matches_enabled,
            'ratings_visible_to_connections' => (bool) $this->ratings_visible_to_connections,
        ];
    }
}
