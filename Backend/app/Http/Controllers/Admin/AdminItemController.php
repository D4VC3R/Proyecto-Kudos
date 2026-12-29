<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\DiscardItemPhotoAction;
use App\Actions\Admin\ModerateItemAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminUpdateItemRequest;
use App\Http\Requests\Admin\DiscardItemPhotoRequest;
use App\Http\Requests\Admin\ListAdminItemsRequest;
use App\Http\Requests\Admin\ModerateItemRequest;
use App\Http\Requests\Admin\StoreItemRequest;
use App\Http\Resources\Items\ItemDetailResource;
use App\Http\Resources\Items\ItemListResource;
use App\Models\Item;
use App\Services\Admin\ModerationAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminItemController extends Controller
{
    private const AUDITED = ['name', 'description', 'images', 'status', 'category_id'];

    public function __construct(private readonly ModerationAuditLogger $moderationAuditLogger) {}

    public function index(ListAdminItemsRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $items = Item::query()
            ->with(['category:id,name,slug', 'creator:id,username,email'])
            ->adminApplyFilters($validated)
            ->when(
                isset($validated['search']) && ! isset($validated['sort_by']),
                fn ($query) => $query->orderByExactness($validated['search']),
                fn ($query) => $query->adminApplySorting($validated['sort_by'] ?? 'created_at', $validated['sort_direction'] ?? 'desc'),
            )
            ->paginate($request->integer('per_page', 20));

        return $this->respondList(ItemListResource::collection($items), $this->paginationMeta($items));
    }

    public function store(StoreItemRequest $request): JsonResponse
    {
        $item = Item::create([...$request->validated(), 'creator_id' => $request->user()->id])
            ->load(['category', 'creator.profile:id,user_id,is_public']);

        return $this->respondMutation('Item creado correctamente.', new ItemDetailResource($item), status: 201);
    }

    public function update(AdminUpdateItemRequest $request, Item $item): JsonResponse
    {
        $before = $item->only(self::AUDITED);
        $item->update($request->safe()->except('moderation_reason'));

        $this->moderationAuditLogger->logItemModeration(
            $item,
            $request->user(),
            'admin_update_item',
            ['before' => $before, 'after' => $item->only(self::AUDITED)],
            $request->validated('moderation_reason'),
        );

        return $this->respondMutation('Item actualizado por administración.', new ItemDetailResource($item->fresh()));
    }

    public function moderate(ModerateItemRequest $request, Item $item, ModerateItemAction $action): JsonResponse
    {
        $moderated = $action->execute($item, $request->user(), $request->validated('status'), $request->validated('reason'));

        return $this->respondMutation('Estado del item actualizado por administración.', new ItemDetailResource($moderated));
    }

    public function discardPhoto(DiscardItemPhotoRequest $request, Item $item, DiscardItemPhotoAction $action): JsonResponse
    {
        $updated = $action->execute($item, $request->user(), $request->validated('source_url'));

        return $this->respondMutation('Foto descartada. En unos minutos se buscará otra.', new ItemDetailResource($updated));
    }

    public function destroy(Request $request, Item $item): JsonResponse
    {
        $item->delete();

        $this->moderationAuditLogger->logItemModeration($item, $request->user(), 'admin_delete_item');

        return $this->respondMutation('Item eliminado correctamente.');
    }
}
