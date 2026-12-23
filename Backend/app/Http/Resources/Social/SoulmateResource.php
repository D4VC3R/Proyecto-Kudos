<?php

namespace App\Http\Resources\Social;

use App\Models\Item;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Persona de «Almas gemelas» (SoulmateService::paginate()). Nunca lleva su edad, su fecha de nacimiento, su ciudad, su
 * correo ni sus notas: de las coincidencias solo sale el título.
 */
class SoulmateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource['user'];

        return [
            'id' => $user->id,
            'name' => $user->username,
            // Para el enlace al perfil: null si no es público.
            'username' => $user->publicUsername(),
            'avatar' => $user->profile->avatar,
            'biography' => $user->hasPublicProfile() ? $user->profile->biography : null,
            // Si quien mira ya ha pulsado «Conectar». Si lo ha pulsado esta persona, no se dice.
            'interested' => $this->resource['interested'],
            'percentage' => $this->resource['percentage'],
            'categories' => $this->resource['categories']->map(fn (array $entry) => [
                'category' => [
                    'id' => $entry['category']->id,
                    'name' => $entry['category']->name,
                    'slug' => $entry['category']->slug,
                    'icon' => $entry['category']->icon,
                ],
                'percentage' => $entry['percentage'],
            ])->all(),
            'matches' => $this->resource['matches']->map(fn (Item $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'category' => ['name' => $item->category->name, 'slug' => $item->category->slug],
            ])->all(),
        ];
    }
}
