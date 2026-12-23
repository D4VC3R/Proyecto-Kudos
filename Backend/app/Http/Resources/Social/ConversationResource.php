<?php

namespace App\Http\Resources\Social;

use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una conversación de la lista, de ChatService::conversationsOf().
 *
 * @mixin Conversation
 */
class ConversationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'partner' => new ChatPartnerResource($this->partnerOf($request->user())),
            'last_message' => [
                'body' => $this->last_body,
                'is_mine' => $this->last_sender_id === $request->user()->id,
                'created_at' => $this->last_message_at->toIso8601String(),
            ],
            'unread_count' => $this->unread_count,
        ];
    }
}
