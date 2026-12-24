<?php

namespace Tests\Concerns;

use App\Models\Item;
use App\Models\Person;

trait CreatesPeople
{
    /** Persona con ficha al día y en el reparto de cada ítem. */
    protected function createPerson(int $id, array $items = [], array $attrs = []): Person
    {
        $person = Person::query()->create([
            'id' => $id,
            'name' => "Persona {$id}",
            'slug' => "persona-{$id}",
            'last_synced_at' => now(),
            'profile_synced_at' => now(),
            ...$attrs,
        ]);

        foreach ($items as $item) {
            $this->addCredit($item, $person);
        }

        return $person;
    }

    protected function addCredit(Item $item, Person $person, string $role = 'cast', ?int $position = 0, ?string $character = null): void
    {
        $item->credits()->insert([
            'item_id' => $item->id,
            'person_id' => $person->id,
            'role' => $role,
            'position' => $position,
            'character' => $character,
        ]);
    }
}
