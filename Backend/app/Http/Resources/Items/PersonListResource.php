<?php

namespace App\Http\Resources\Items;

use App\Models\Person;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una persona entre los resultados de una búsqueda.
 *
 * @mixin Person
 */
class PersonListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'name' => $this->name,
            'slug' => $this->slug,
            'photo' => $this->photo(),
            /** @var list<'director'|'creator'|'cast'> Del que tiene en más títulos al que menos. */
            'roles' => $this->credits->countBy('role')->sortDesc()->keys(),
        ];
    }
}
