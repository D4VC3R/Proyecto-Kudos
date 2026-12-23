<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Lists\AddItemToListAction;
use App\Actions\Lists\RemoveItemFromListAction;
use App\Actions\Lists\ReorderListItemsAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lists\AddListItemRequest;
use App\Http\Requests\Lists\ReorderListItemsRequest;
use App\Http\Requests\Lists\StoreEditorialListRequest;
use App\Http\Requests\Lists\UpdateEditorialListRequest;
use App\Http\Resources\Lists\UserListResource;
use App\Models\UserList;
use App\Services\Items\HomeFeedService;
use Illuminate\Http\JsonResponse;

/**
 * Gestión de las listas editoriales por parte del administrador.
 * Cada escritura borra la caché de la portada (HomeFeedService::forgetCache).
 */
class AdminListController extends Controller
{
    public function __construct(
        private readonly AddItemToListAction $addItem,
        private readonly RemoveItemFromListAction $removeItem,
        private readonly ReorderListItemsAction $reorderItems,
    ) {}

    /**
     * GET /api/admin/lists: las listas editoriales, las editadas más recientemente primero.
     */
    public function index(): JsonResponse
    {
        $lists = UserList::query()->editorial()->orderByDesc('updated_at')->orderByDesc('id')->get();

        return $this->respondData(UserListResource::collection($lists));
    }

    /**
     * POST /api/admin/lists: crea una lista editorial, siempre pública.
     */
    public function store(StoreEditorialListRequest $request): JsonResponse
    {
        $list = UserList::create([
            ...$request->validated(),
            'user_id' => $request->user()->id,
            'is_editorial' => true,
            'visibility' => UserList::VISIBILITY_PUBLIC,
        ]);

        HomeFeedService::forgetCache();

        return $this->respondMutation('Lista creada correctamente.', new UserListResource($list->fresh()), status: 201);
    }

    /**
     * GET /api/admin/lists/{list}: la lista con todas sus entradas, también las de ítems inactivos o borrados.
     */
    public function show(UserList $list): JsonResponse
    {
        return $this->respondData(new UserListResource($list->loadEntries()));
    }

    /**
     * PUT /api/admin/lists/{list}: edita título, descripción, numeración o portada. El slug no cambia.
     */
    public function update(UpdateEditorialListRequest $request, UserList $list): JsonResponse
    {
        $list->update($request->validated());

        HomeFeedService::forgetCache();

        return $this->respondMutation('Lista actualizada correctamente.', new UserListResource($list->fresh()->loadEntries()));
    }

    /**
     * DELETE /api/admin/lists/{list}: borrado suave.
     */
    public function destroy(UserList $list): JsonResponse
    {
        $list->delete();

        HomeFeedService::forgetCache();

        return $this->respondMutation('Lista eliminada correctamente.');
    }

    /**
     * POST /api/admin/lists/{list}/items: añade un ítem al final.
     */
    public function addItem(AddListItemRequest $request, UserList $list): JsonResponse
    {
        $validated = $request->validated();

        $this->addItem->execute($list, $validated['item_id'], $validated['note'] ?? null);

        HomeFeedService::forgetCache();

        return $this->respondMutation('Ítem añadido a la lista.', new UserListResource($list->fresh()->loadEntries()), status: 201);
    }

    /**
     * DELETE /api/admin/lists/{list}/items/{itemId}: quita un ítem y renumera las posiciones.
     */
    public function removeItem(UserList $list, string $itemId): JsonResponse
    {
        $entry = $list->listItems()->where('item_id', $itemId)->firstOrFail();

        $this->removeItem->execute($list, $entry);

        HomeFeedService::forgetCache();

        return $this->respondMutation('Ítem quitado de la lista.', new UserListResource($list->fresh()->loadEntries()));
    }

    /**
     * PUT /api/admin/lists/{list}/items/order: reordena. Hay que enviar todos los ítems de la lista.
     */
    public function reorder(ReorderListItemsRequest $request, UserList $list): JsonResponse
    {
        $this->reorderItems->execute($list, $request->validated('item_ids'));

        HomeFeedService::forgetCache();

        return $this->respondMutation('Orden actualizado.', new UserListResource($list->fresh()->loadEntries()));
    }
}
