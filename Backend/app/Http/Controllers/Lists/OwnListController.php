<?php

namespace App\Http\Controllers\Lists;

use App\Actions\Lists\AddItemToListAction;
use App\Actions\Lists\CreateUserListAction;
use App\Actions\Lists\RemoveItemFromListAction;
use App\Actions\Lists\ReorderListItemsAction;
use App\Actions\Lists\UpdateOwnListAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lists\AddListItemRequest;
use App\Http\Requests\Lists\ListOwnListsRequest;
use App\Http\Requests\Lists\ReorderListItemsRequest;
use App\Http\Requests\Lists\StoreOwnListRequest;
use App\Http\Requests\Lists\UpdateOwnListItemNoteRequest;
use App\Http\Requests\Lists\UpdateOwnListRequest;
use App\Http\Resources\Lists\UserListResource;
use App\Models\UserList;
use Illuminate\Http\JsonResponse;

/**
 * Listas propias del usuario. No llama a HomeFeedService::forgetCache(): en la portada solo salen
 * listas editoriales.
 */
class OwnListController extends Controller
{
    public function __construct(
        private readonly CreateUserListAction $createList,
        private readonly UpdateOwnListAction $updateList,
        private readonly AddItemToListAction $addItem,
        private readonly RemoveItemFromListAction $removeItem,
        private readonly ReorderListItemsAction $reorderItems,
    ) {}

    /**
     * GET /api/profile/lists: las listas propias (no editoriales), las editadas más recientemente primero.
     * Con ?item_id= cada lista indica si ya contiene ese ítem (`contains_item`).
     * Cada lista trae en `items` sus primeras entradas visibles (vista previa del collage); el total sigue en `items_count`.
     */
    public function index(ListOwnListsRequest $request): JsonResponse
    {
        $itemId = $request->validated('item_id');

        $lists = UserList::query()
            ->where('user_id', $request->user()->id)
            ->personal()
            ->when($itemId, fn ($q) => $q->withExists(['listItems as contains_item' => fn ($e) => $e->where('item_id', $itemId)]))
            ->withPreviewItems()
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->get();

        return $this->respondData(UserListResource::collection($lists), [
            'total' => $lists->count(),
            'max_lists' => config('kudos.lists.max_per_user'),
            'max_items' => config('kudos.lists.max_items'),
        ]);
    }

    /**
     * POST /api/profile/lists: crea una lista propia, privada salvo que se elija otra visibilidad.
     */
    public function store(StoreOwnListRequest $request): JsonResponse
    {
        $list = $this->createList->execute($request->user(), $request->validated());

        return $this->respondMutation('Lista creada correctamente.', new UserListResource($list), status: 201);
    }

    /**
     * GET /api/profile/lists/{list}: la lista con todas sus entradas, también las de ítems inactivos o borrados.
     */
    public function show(UserList $list): JsonResponse
    {
        return $this->respondData(new UserListResource($list->loadEntries()));
    }

    /**
     * PUT /api/profile/lists/{list}: edita título, descripción, visibilidad, numeración o portada. El slug no cambia.
     */
    public function update(UpdateOwnListRequest $request, UserList $list): JsonResponse
    {
        $rewards = $this->updateList->execute($list, $request->validated());

        return $this->respondMutation(
            'Lista actualizada correctamente.',
            new UserListResource($list->fresh()->loadEntries()),
            meta: $this->kudosMeta($request->user(), $rewards),
        );
    }

    /**
     * DELETE /api/profile/lists/{list}: borrado suave.
     */
    public function destroy(UserList $list): JsonResponse
    {
        $list->delete();

        return $this->respondMutation('Lista eliminada correctamente.');
    }

    /**
     * POST /api/profile/lists/{list}/items: añade un ítem activo al final.
     */
    public function addItem(AddListItemRequest $request, UserList $list): JsonResponse
    {
        $validated = $request->validated();

        $rewards = $this->addItem->execute($list, $validated['item_id'], $validated['note'] ?? null);

        return $this->respondMutation(
            'Ítem añadido a la lista.',
            new UserListResource($list->fresh()->loadEntries()),
            meta: $this->kudosMeta($request->user(), $rewards),
            status: 201,
        );
    }

    /**
     * PATCH /api/profile/lists/{list}/items/{itemId}: cambia la nota de una entrada (null la borra).
     */
    public function updateItemNote(UpdateOwnListItemNoteRequest $request, UserList $list, string $itemId): JsonResponse
    {
        $entry = $list->listItems()->where('item_id', $itemId)->firstOrFail();

        $entry->update(['note' => $request->validated('note')]);
        $list->touch();

        return $this->respondMutation('Nota guardada.', new UserListResource($list->fresh()->loadEntries()));
    }

    /**
     * DELETE /api/profile/lists/{list}/items/{itemId}: quita un ítem y renumera las posiciones.
     */
    public function removeItem(UserList $list, string $itemId): JsonResponse
    {
        $entry = $list->listItems()->where('item_id', $itemId)->firstOrFail();

        $this->removeItem->execute($list, $entry);

        return $this->respondMutation('Ítem quitado de la lista.', new UserListResource($list->fresh()->loadEntries()));
    }

    /**
     * PUT /api/profile/lists/{list}/items/order: reordena. Hay que enviar todos los ítems de la lista.
     */
    public function reorder(ReorderListItemsRequest $request, UserList $list): JsonResponse
    {
        $this->reorderItems->execute($list, $request->validated('item_ids'));

        return $this->respondMutation('Orden actualizado.', new UserListResource($list->fresh()->loadEntries()));
    }
}
