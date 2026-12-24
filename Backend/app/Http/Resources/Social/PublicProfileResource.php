<?php

namespace App\Http\Resources\Social;

use App\Http\Resources\Account\BadgeResource;
use App\Http\Resources\Account\CulturalDnaResource;
use App\Http\Resources\Items\ItemListResource;
use App\Http\Resources\Lists\UserListResource;
use App\Models\ItemComment;
use App\Models\User;
use App\Models\UserBadge;
use App\Models\Vote;
use App\Support\KudosLevel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Perfil público de un usuario (GET /api/users/{username}). Solo datos que el usuario ha decidido publicar:
 * nunca el correo, la ciudad, la fecha de nacimiento, los enlaces ni los intereses.
 */
class PublicProfileResource extends JsonResource
{
    public function __construct(
        User $resource,
        private readonly Collection $topByCategory,
        private readonly Collection $lists,
        private readonly Collection $reviews,
        private readonly ?array $dna,
        private readonly bool $isOwner,
        private readonly int $followersCount,
        private readonly bool $isFollowing,
        private readonly bool $canFollow,
    ) {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, // el frontend lo usa para "Reportar" (reportable_id)
            'username' => $this->username,
            'name' => $this->username,
            'avatar' => $this->profile?->avatar,
            'biography' => $this->profile?->biography,
            'is_public' => (bool) $this->profile?->is_public,
            'is_owner' => $this->isOwner,
            'followers_count' => $this->followersCount,
            'is_following' => $this->isFollowing,
            'can_follow' => $this->canFollow,
            'member_since' => $this->created_at?->toIso8601String(),
            'level' => KudosLevel::current($this->total_kudos),
            // Sin la fecha: «Alma gemela» llega a la vez a las dos personas, y compararla diría quién ha conectado con quién.
            'badges' => $this->badges->map(fn (UserBadge $badge) => Arr::except((new BadgeResource($badge))->toArray($request), 'earned_at'))->all(),
            'top_by_category' => $this->topByCategory->map(fn (array $group) => [
                'category' => [
                    'id' => $group['category']->id,
                    'name' => $group['category']->name,
                    'slug' => $group['category']->slug,
                    'icon' => $group['category']->icon,
                ],
                'items' => $group['votes']->map(fn (Vote $vote) => [
                    'rating' => $vote->rating,
                    'item' => new ItemListResource($vote->item),
                ])->all(),
            ])->all(),
            'lists' => UserListResource::collection($this->lists),
            'reviews' => $this->reviews->map(fn (ItemComment $review) => [
                'id' => $review->id,
                'content' => $review->content,
                'rating' => $review->vote?->type === Vote::TYPE_VOTE ? $review->vote->rating : null,
                'created_at' => $review->created_at?->toIso8601String(),
                'item' => new ItemListResource($review->item),
            ])->all(),
            // Solo si su dueño lo enseña y ya tiene ADN: a los demás no se les dice cuántos títulos le faltan.
            'dna' => $this->dna === null || $this->dna['missing'] > 0 ? null : new CulturalDnaResource($this->dna),
        ];
    }
}
