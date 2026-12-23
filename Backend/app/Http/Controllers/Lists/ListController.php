<?php

namespace App\Http\Controllers\Lists;

use App\Http\Controllers\Controller;
use App\Http\Resources\Lists\UserListResource;
use App\Models\UserList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Listas públicas.
 */
class ListController extends Controller
{
    /**
     * GET /api/lists/{slug}: público. Una lista `unlisted` se ve con el enlace; una `private` da 404
     * a todos salvo a su dueño, que la ve; con un bloqueo entre quien mira y su dueño, también 404. Con sesión añade
     * `liked_by_me`. Incluye `author`. Solo salen las entradas con ítem activo de una categoría activa.
     */
    public function show(Request $request, UserList $list): JsonResponse
    {
        Gate::authorize('view', $list);

        $viewer = $request->user();

        $list->setRelation('listItems', $list->visibleListItems()->with([
            'item' => fn ($query) => $query->with('category')
                ->when($viewer, fn ($q) => $q->with(['userVote' => fn ($vote) => $vote->where('user_id', $viewer->id)])),
        ])->get());

        if ($viewer) {
            $list->loadExists(['likes as liked_by_me' => fn ($q) => $q->where('users.id', $viewer->id)]);
        }

        $list->loadMissing(['user:id,username', 'user.profile:id,user_id,avatar,is_public']);

        return $this->respondData(new UserListResource($list));
    }
}
