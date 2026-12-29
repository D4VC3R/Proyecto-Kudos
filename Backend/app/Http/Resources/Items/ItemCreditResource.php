<?php

namespace App\Http\Resources\Items;

use App\Models\ItemCredit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una persona en la ficha de un ítem, con su papel.
 *
 * @mixin ItemCredit
 */
class ItemCreditResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->person->uuid,
            'name' => $this->person->name,
            // null si no tiene ficha: es lo que permite enlazarla.
            'slug' => $this->personWithProfile?->slug,
            /** @var 'director'|'creator'|'cast' */
            'role' => $this->role,
            'character' => $this->character,
            'photo' => $this->person->photo(),
        ];
    }
}
