<?php

namespace App\Http\Controllers\Social;

use App\Actions\Social\FollowUserAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\Social\ChatPartnerResource;
use App\Models\User;
use App\Services\Social\FollowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Seguir perfiles públicos. Quién sigue a una persona solo lo ve ella; los demás, cuántos son (perfil público).
 */
class FollowController extends Controller
{
    /**
     * POST /api/follows/{user}: sigue a una persona. Idempotente. Si su perfil no se puede ver, 404 sin decir por qué.
     */
    public function store(Request $request, User $user, FollowUserAction $follow): JsonResponse
    {
        $follow->execute($request->user(), $user);

        return $this->respondMutation('Ahora sigues a esta persona, que verá tu nombre entre sus seguidores.');
    }

    /**
     * DELETE /api/follows/{user}: deja de seguirla, aunque su perfil ya no se vea. Idempotente, y no la avisa.
     */
    public function destroy(Request $request, User $user): JsonResponse
    {
        $request->user()->following()->detach($user->id);

        return $this->respondMutation('Has dejado de seguir a esta persona.');
    }

    /**
     * GET /api/profile/followers: los seguidores del usuario, del más reciente al más antiguo.
     */
    public function followers(Request $request, FollowService $followService): JsonResponse
    {
        $followers = $followService->followersOf($request->user())
            ->with('profile:id,user_id,avatar,is_public')
            ->orderByDesc('follows.created_at')
            ->orderBy('users.id')
            ->paginate(config('kudos.follows.followers_per_page'));

        return $this->respondList(ChatPartnerResource::collection($followers->getCollection()), $this->paginationMeta($followers));
    }

    /**
     * DELETE /api/profile/followers/{user}: quita a un seguidor. Idempotente, y no lo avisa.
     */
    public function removeFollower(Request $request, User $user): JsonResponse
    {
        $request->user()->followers()->detach($user->id);

        return $this->respondMutation('Esta persona ya no te sigue.');
    }
}
