<?php

namespace App\Http\Resources\Social;

use App\Http\Resources\Items\ItemListResource;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Mensaje de una conversación, para una de sus dos personas.
 *
 * @mixin Message
 */
class MessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isMine = $this->sender_id === $request->user()->id;

        return [
            'id' => $this->id,
            'position' => $this->position,
            // Para reconocer los envíos propios que aún se estaban confirmando.
            'client_id' => $this->when($isMine, $this->client_id),
            'is_mine' => $isMine,
            'body' => $this->body,
            // Solo en las recomendaciones: null si la ficha ya no está visible.
            'item' => $this->when($this->item_id !== null, fn () => $this->item ? new ItemListResource($this->item) : null),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
