<?php

namespace Tests\Concerns;

use App\Models\Item;
use App\Models\ListItem;
use App\Models\UserList;

trait CreatesLists
{
    /**
     * Añade un ítem a una lista y actualiza su contador, como hace la API.
     */
    protected function addEntry(UserList $list, Item $item, int $position, ?string $note = null): ListItem
    {
        $entry = ListItem::factory()->create([
            'list_id' => $list->id,
            'item_id' => $item->id,
            'position' => $position,
            'note' => $note,
        ]);
        $list->update(['items_count' => $list->listItems()->count()]);

        return $entry;
    }
}
