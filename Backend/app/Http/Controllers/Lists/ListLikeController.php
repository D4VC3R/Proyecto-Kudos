<?php

namespace App\Http\Controllers\Lists;

use App\Actions\Lists\LikeListAction;
use App\Actions\Lists\UnlikeListAction;
use App\Http\Controllers\Controller;
use App\Models\UserList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Me gusta" de listas. Ambas operaciones son idempotentes.
 */
class ListLikeController extends Controller
{
    public function __construct(
        private readonly LikeListAction $like,
        private readonly UnlikeListAction $unlike,
    ) {}

    /**
     * POST /api/lists/{list}/like: da "me gusta". Privada ajena o con un bloqueo entre los dos: 404; lista propia: 403.
     */
    public function store(Request $request, UserList $list): JsonResponse
    {
        $result = $this->like->execute($list, $request->user());

        return $this->respondMutation('Te gusta esta lista.', $result);
    }

    /**
     * DELETE /api/lists/{list}/like: quita el "me gusta".
     */
    public function destroy(Request $request, UserList $list): JsonResponse
    {
        $result = $this->unlike->execute($list, $request->user());

        return $this->respondMutation('Ya no te gusta esta lista.', $result);
    }
}
