<?php

namespace App\Http\Resources\Account;

use App\Models\Profile;
use App\Services\Account\BadgeService;
use App\Support\KudosLevel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Perfil completo, solo para su dueño: el público es PublicProfileResource. Espera la relación `user` ya cargada.
 *
 * @mixin Profile
 */
class ProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'avatar' => $this->avatar,
            'biography' => $this->biography,
            'social_links' => $this->social_links,
            'city' => $this->city,
            'birthdate' => $this->birthdate?->format('Y-m-d'),
            'interests' => $this->interests ?? [],
            'watch_provider_ids' => $this->watch_provider_ids ?? [],
            'total_kudos' => $this->user->total_kudos,
            'level' => KudosLevel::current($this->user->total_kudos),
            'next_level' => KudosLevel::next($this->user->total_kudos),
            'badges' => array_map(
                fn (array $entry) => [...(new BadgeResource($entry['badge']))->toArray($request), 'progress' => $entry['progress']],
                app(BadgeService::class)->overview($this->user),
            ),
            'creations_accepted' => $this->user->creations_accepted,
            // El nombre de usuario y el correo viven en users.
            'username' => $this->user->username,
            'email' => $this->user->email,
            'is_public' => $this->is_public,
            'show_dna' => $this->show_dna,
            'soulmates_enabled' => $this->soulmates_enabled,
            'wishlist_matches_enabled' => $this->wishlist_matches_enabled,
            'ratings_visible_to_connections' => $this->ratings_visible_to_connections,
            'push_connections' => (bool) $this->push_connections,
            'push_messages' => (bool) $this->push_messages,
            'push_releases' => (bool) $this->push_releases,
            'push_offer_dismissed' => $this->push_offer_dismissed,
            'getting_started_dismissed' => $this->getting_started_dismissed,
            'social_settings_decided' => $this->social_settings_decided,
        ];
    }
}
