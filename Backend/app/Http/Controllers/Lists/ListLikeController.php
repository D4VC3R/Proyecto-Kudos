<?php

namespace App\Http\Controllers\Lists;

use App\Actions\Lists\LikeListAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\Lists\UserListResource;
use App\Models\User;
use App\Models\UserList;
use App\Services\Social\UserBlockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Me gusta" de listas. Darlo y quitarlo son operaciones idempotentes.
 */
class ListLikeController extends Controller
{
    public function __construct(private readonly LikeListAction $likeList) {}

    /**
     * GET /api/profile/lists/liked: las listas que le gustan al usuario, del "me gusta" más reciente al más antiguo.
     */
    public function index(Request $request, UserBlockService $blocks): JsonResponse
    {
        $user = $request->user();

        $lists = $user->likedLists()
            // Solo las que puede ver: la regla de UserListPolicy::view, en la consulta. La propia nunca está aquí.
            ->where('visibility', '!=', UserList::VISIBILITY_PRIVATE)
            ->where(fn ($query) => $query->where('is_editorial', true)
                ->orWhereNotIn('lists.user_id', $blocks->blockedIds($user)))
            ->withPreviewItems()
            ->with(['user:id,username', 'user.'.User::PUBLIC_CARD])
            ->orderByDesc('list_likes.created_at')
            ->orderBy('lists.id')
            ->paginate(config('kudos.lists.liked_per_page'));

        return $this->respondList(UserListResource::collection($lists->getCollection()), $this->paginationMeta($lists));
    }

    /**
     * POST /api/lists/{list}/like: da "me gusta". Privada ajena o con un bloqueo entre los dos: 404; lista propia: 403.
     */
    public function store(Request $request, UserList $list): JsonResponse
    {
        $result = $this->likeList->execute($list, $request->user());

        return $this->respondMutation('Te gusta esta lista.', $result);
    }

    /**
     * DELETE /api/lists/{list}/like: quita el "me gusta".
     */
    public function destroy(Request $request, UserList $list): JsonResponse
    {
        $result = $this->likeList->execute($list, $request->user(), liked: false);

        return $this->respondMutation('Ya no te gusta esta lista.', $result);
    }
}
