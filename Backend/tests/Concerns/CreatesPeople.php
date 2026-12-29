<?php

namespace Tests\Concerns;

use App\Models\Item;
use App\Models\Person;

trait CreatesPeople
{
    /** Persona de TMDB con ficha al día y en el reparto de cada ítem. */
    protected function createPerson(int $tmdbId, array $items = [], array $attrs = []): Person
    {
        $person = Person::query()->create([
            'name' => "Persona {$tmdbId}",
            'slug' => "persona-{$tmdbId}",
            'last_synced_at' => now(),
            'profile_synced_at' => now(),
            ...$attrs,
        ]);
        $person->sources()->create(['provider' => 'tmdb', 'external_id' => $tmdbId]);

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
