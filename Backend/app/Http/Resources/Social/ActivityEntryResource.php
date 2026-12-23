<?php

namespace App\Http\Resources\Social;

use App\Http\Resources\Items\ItemListResource;
use App\Http\Resources\Lists\UserListResource;
use App\Models\Vote;
use App\Services\Social\ActivityService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * Algo que ha hecho una persona a la que sigue el usuario (GET /api/activity): `type` es rating, review o list. Requiere las
 * entradas de ActivityService.
 */
class ActivityEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $subject = $this->subject;
        $isList = $this->type === ActivityService::TYPE_LIST;
        $vote = $this->type === ActivityService::TYPE_REVIEW ? $subject->vote : $subject;

        return [
            'id' => $this->id,
            'type' => $this->type,
            'happened_at' => Carbon::parse($this->happened_at)->toIso8601String(),
            'user' => new ChatPartnerResource($this->user),
            // La nota de una reseña es null si el título ya no está valorado.
            'rating' => $this->when(! $isList, fn () => $vote?->type === Vote::TYPE_VOTE ? $vote->rating : null),
            'content' => $this->when($this->type === ActivityService::TYPE_REVIEW, fn () => $subject->content),
            'item' => $this->when(! $isList, fn () => new ItemListResource($subject->item)),
            'list' => $this->when($isList, fn () => new UserListResource($subject)),
        ];
    }
}
