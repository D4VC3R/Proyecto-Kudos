<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ModerateItemAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminUpdateItemRequest;
use App\Http\Requests\Admin\ListAdminItemsRequest;
use App\Http\Requests\Admin\ModerateItemRequest;
use App\Http\Resources\ItemDetailResource;
use App\Http\Resources\ItemListResource;
use App\Models\Item;
use App\Services\ModerationAuditLogger;
use Illuminate\Http\JsonResponse;

/*
 * Controlador para la gestión de items desde el panel de administración.
 * Aquí se manejan las operaciones CRUD y de moderación específicas para los items.
 * Se ha simplificado el código eliminando el repositorio y utilizando Eloquent directamente,
 * aprovechando los scopes para mantener la lógica de filtrado y ordenación limpia.
 */
class AdminItemController extends Controller
{
    public function __construct(
        protected ModerationAuditLogger $moderationAuditLogger,
    ) {}

    public function index(ListAdminItemsRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $perPage = (int) ($validated['per_page'] ?? 20);

        $items = Item::query()
            ->with(['category:id,name,slug', 'creator:id,name,email'])
            ->adminApplyFilters($validated)
            ->adminApplySorting($validated['sort_by'] ?? 'created_at', $validated['sort_direction'] ?? 'desc')
            ->paginate(min(max($perPage, 1), 100));

        return $this->respondList(
            data: ItemListResource::collection($items),
            meta: [
                ...$this->paginationMeta($items),
            ],
        );
    }

    public function update(AdminUpdateItemRequest $request, Item $item): JsonResponse
    {
        $admin = $request->user();
        $payload = $request->validated();
        $reason = $payload['moderation_reason'] ?? null;
        unset($payload['moderation_reason']);

        // Guardar estado previo para la auditoría
        $before = $item->only(['name', 'description', 'images', 'status', 'category_id']);

        // Actualizar directamente usando Eloquent
        $item->update($payload);

        // Guardar estado posterior
        $after = $item->only(['name', 'description', 'images', 'status', 'category_id']);
        $this->moderationAuditLogger->logItemModeration(
            $item, $admin, 'admin_update_item', ['before' => $before, 'after' => $after], $reason
        );

        return $this->respondMutation('Item actualizado por administración.', new ItemDetailResource($item->fresh()));
    }

    public function moderate(ModerateItemRequest $request, Item $item, ModerateItemAction $action): JsonResponse
    {
        $validated = $request->validated();

        $moderated = $action->execute($item, $request->user(), $validated['status'], $validated['reason'] ?? null);

        return $this->respondMutation('Estado del item actualizado por administración.', new ItemDetailResource($moderated));
    }
}
