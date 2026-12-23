<?php

namespace App\Http\Resources\Social;

use App\Http\Resources\Items\ItemListResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Lo que enseña un enlace de comparación (GET /api/comparisons/{code}). De quien invita solo salen el nombre, el avatar,
 * cuántos títulos ha valorado y sus notas en las coincidencias y los desacuerdos: `suggestions` no dice las suyas.
 */
class ComparisonResource extends JsonResource
{
    /**
     * @param  User  $resource  Quien invita, con `profile` y `rated_count` cargados.
     * @param  array|null  $comparison  Resultado de ComparisonService::compare() y `connection_status`, o null si no hay con quién comparar.
     */
    public function __construct(User $resource, private readonly bool $isOwner, private readonly ?array $comparison)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'inviter' => [
                'name' => $this->username,
                'avatar' => $this->profile?->avatar,
                'rated_count' => (int) $this->rated_count,
            ],
            'is_owner' => $this->isOwner,
            'comparison' => $this->comparison === null ? null : [
                // connected, interested (ha pulsado quien mira; si solo ha pulsado quien invita, no se dice) o null.
                'connection_status' => $this->comparison['connection_status'],
                'percentage' => $this->comparison['percentage'],
                'common' => $this->comparison['common'],
                'missing' => $this->comparison['missing'],
                'categories' => $this->comparison['categories']->map(fn (array $entry) => [
                    'category' => [
                        'id' => $entry['category']->id,
                        'name' => $entry['category']->name,
                        'slug' => $entry['category']->slug,
                        'icon' => $entry['category']->icon,
                    ],
                    'percentage' => $entry['percentage'],
                    'common' => $entry['common'],
                    'missing' => $entry['missing'],
                ])->all(),
                'matches' => $this->ratedItems($this->comparison['matches']),
                'disagreements' => $this->ratedItems($this->comparison['disagreements']),
                'suggestions' => ItemListResource::collection($this->comparison['suggestions']),
            ],
        ];
    }

    private function ratedItems(Collection $votes): array
    {
        return $votes->map(fn (array $vote) => [
            'item' => new ItemListResource($vote['item']),
            'viewer_rating' => $vote['viewer_rating'],
            'inviter_rating' => $vote['inviter_rating'],
        ])->all();
    }
}
