<?php

namespace App\Http\Controllers\Items;

use App\Actions\Items\CreateItemCommentAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Items\ListItemCommentsRequest;
use App\Http\Requests\Items\StoreItemCommentRequest;
use App\Http\Requests\Items\UpdateItemCommentRequest;
use App\Http\Resources\Items\ItemCommentResource;
use App\Models\Item;
use App\Models\ItemComment;
use App\Services\Social\UserBlockService;
use Illuminate\Http\JsonResponse;

class ItemCommentController extends Controller
{
    public function index(ListItemCommentsRequest $request, Item $item, UserBlockService $userBlockService): JsonResponse
    {
        $user = $request->user();
        $includeHidden = $user?->hasRole('admin') ?? false;

        // Una sola consulta por petición, haya los comentarios que haya.
        $blockedIds = $user ? $userBlockService->blockedIds($user)->pluck('user_id')->all() : [];

        // Los ocultos solo los ven el admin y su autor (en los dos niveles).
        $visible = function ($query) use ($includeHidden, $user) {
            if ($includeHidden) {
                return;
            }
            $query->where(function ($q) use ($user) {
                $q->where('is_hidden', false);
                if ($user) {
                    $q->orWhere('user_id', $user->id);
                }
            });
        };

        $visibleReplies = fn ($query) => $query->tap($visible)->whereNotIn('user_id', $blockedIds);

        // Solo comentarios principales; primero las reseñas (con su nota) y dentro de cada grupo los más recientes.
        // Las respuestas van anidadas, de la más antigua a la más reciente.
        $comments = ItemComment::query()
            ->where('item_id', $item->id)
            ->whereNull('parent_id')
            ->with([
                ...ItemComment::AUTHOR_RELATIONS,
                'vote:id,type,rating',
                'replies' => fn ($query) => $query->tap($visibleReplies)
                    ->with(ItemComment::AUTHOR_RELATIONS)->oldest()->orderBy('id'),
            ])
            ->tap($visible)
            // Con un bloqueo, el comentario solo sigue ahí si tiene respuestas de otros, como hueco del hilo.
            ->when($blockedIds !== [], fn ($query) => $query->where(fn ($q) => $q
                ->whereNull('user_id')
                ->orWhereNotIn('user_id', $blockedIds)
                ->orWhereHas('replies', $visibleReplies)))
            // Una reseña bloqueada se ordena como un comentario sin nota: en el sitio de las reseñas delataría el bloqueo.
            ->orderByRaw('vote_id IS NULL OR user_id = ANY(?::uuid[])', ['{'.implode(',', $blockedIds).'}'])
            ->latest()
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        $comments->getCollection()->whereIn('user_id', $blockedIds)->each->hideAuthor();

        return $this->respondList(
            data: ItemCommentResource::collection($comments),
            meta: $this->paginationMeta($comments),
            links: [
                'first' => $comments->url(1),
                'last' => $comments->url($comments->lastPage()),
                'prev' => $comments->previousPageUrl(),
                'next' => $comments->nextPageUrl(),
            ],
        );
    }

    public function store(StoreItemCommentRequest $request, Item $item, CreateItemCommentAction $createComment): JsonResponse
    {
        $payload = $request->validated();

        ['comment' => $comment, 'rewards' => $rewards] = $createComment->execute(
            item: $item,
            author: $request->user(),
            content: $payload['content'],
            parent: $request->parentComment(),
            reviewVote: $request->reviewVote(),
        );

        return $this->respondMutation(
            message: 'Comentario registrado correctamente.',
            data: new ItemCommentResource($comment->load([...ItemComment::AUTHOR_RELATIONS, 'vote:id,type,rating'])),
            meta: $this->kudosMeta($request->user(), $rewards),
            status: 201,
        );
    }

    public function update(UpdateItemCommentRequest $request, ItemComment $comment): JsonResponse
    {
        $comment->update($request->validated());

        return $this->respondMutation(
            message: 'Comentario actualizado correctamente.',
            data: new ItemCommentResource($comment->fresh(ItemComment::AUTHOR_RELATIONS)),
        );
    }
}
