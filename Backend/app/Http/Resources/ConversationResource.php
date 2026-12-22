<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una conversación de la lista. El recurso es la otra persona, de ChatService::conversationsOf().
 *
 * @mixin User
 */
class ConversationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'partner' => new ChatPartnerResource($this->resource),
            'last_message' => [
                'body' => $this->last_body,
                'is_mine' => $this->last_sender_id === $request->user()->id,
                'created_at' => $this->last_message_at->toIso8601String(),
            ],
            'unread_count' => $this->unread_count,
        ];
    }
}
