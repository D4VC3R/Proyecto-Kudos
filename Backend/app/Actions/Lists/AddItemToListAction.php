<?php

namespace App\Actions\Lists;

use App\Models\ListItem;
use App\Models\UserList;
use App\Services\Account\KudosService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Añade un ítem al final de una lista y actualiza su contador de ítems.
 */
class AddItemToListAction
{
    public function __construct(private readonly KudosService $kudosService) {}

    /**
     * Bloquea la lista, calcula la siguiente posición (1..n sin huecos) y crea la entrada.
     *
     * @return list<array{reason: string, label: string, kudos_amount: int}> Las recompensas dadas al dueño.
     *
     * @throws ValidationException Si la lista ya tiene el máximo de ítems o el ítem ya está en ella
     *                             (carrera de dos altas simultáneas).
     */
    public function execute(UserList $list, string $itemId, ?string $note = null): array
    {
        return DB::transaction(function () use ($list, $itemId, $note) {
            $locked = UserList::query()->whereKey($list->getKey())->lockForUpdate()->first();

            // Límite de ítems por lista: vale para las listas editoriales y las de usuario.
            $max = config('kudos.lists.max_items');
            if (ListItem::query()->where('list_id', $list->id)->count() >= $max) {
                throw ValidationException::withMessages(['item_id' => "La lista ya tiene el máximo de {$max} ítems."]);
            }

            if (ListItem::query()->where('list_id', $list->id)->where('item_id', $itemId)->exists()) {
                throw ValidationException::withMessages(['item_id' => 'El ítem ya está en la lista.']);
            }

            $position = (int) ListItem::query()->where('list_id', $list->id)->max('position') + 1;

            ListItem::create([
                'list_id' => $list->id,
                'item_id' => $itemId,
                'position' => $position,
                'note' => $note,
            ]);

            // forceFill + save también actualiza updated_at (orden de las listas de la portada).
            $list->forceFill(['items_count' => ListItem::query()->where('list_id', $list->id)->count()])->save();

            // Solo al llegar al mínimo: las listas que ya lo pasaban no cobran por cada ítem nuevo.
            $published = $locked->visibility === UserList::VISIBILITY_PUBLIC && ! $locked->is_editorial;

            return $published && $list->items_count === config('kudos.rewards.list_published.min_items')
                ? $this->kudosService->processListPublished($list)
                : [];
        });
    }
}
