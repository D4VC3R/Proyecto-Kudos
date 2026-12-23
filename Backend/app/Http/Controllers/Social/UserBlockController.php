<?php

namespace App\Http\Controllers\Social;

use App\Actions\Social\BlockUserAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\Social\BlockedUserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Personas bloqueadas por el usuario. A la otra persona no se le avisa, y ninguna respuesta le dice que la han bloqueado.
 */
class UserBlockController extends Controller
{
    /**
     * GET /api/profile/blocks: las personas que ha bloqueado el usuario, de la más reciente a la más antigua.
     */
    public function index(Request $request): JsonResponse
    {
        $blocked = $request->user()->blockedUsers()
            ->with('profile:id,user_id,avatar')
            ->orderByDesc('user_blocks.created_at')
            ->orderBy('users.username')
            ->get();

        return $this->respondData(BlockedUserResource::collection($blocked));
    }

    /**
     * POST /api/profile/blocks/{user}: bloquea. Idempotente. A uno mismo o a la administración: 422.
     */
    public function store(Request $request, User $user, BlockUserAction $block): JsonResponse
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['user' => 'No puedes bloquearte a ti mismo.']);
        }

        if ($user->hasRole('admin')) {
            throw ValidationException::withMessages(['user' => 'No puedes bloquear a la administración.']);
        }

        $block->execute($request->user(), $user);

        return $this->respondMutation('Has bloqueado a esta persona.');
    }

    /**
     * DELETE /api/profile/blocks/{user}: desbloquea. Idempotente. Solo quita el bloqueo propio, no el que haya hecho la otra persona.
     */
    public function destroy(Request $request, User $user): JsonResponse
    {
        $request->user()->blockedUsers()->detach($user->id);

        return $this->respondMutation('Has desbloqueado a esta persona.');
    }
}
