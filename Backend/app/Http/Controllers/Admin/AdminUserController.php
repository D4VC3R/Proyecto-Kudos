<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\BanUserAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BanUserRequest;
use App\Http\Requests\Admin\ListAdminUsersRequest;
use App\Http\Resources\Admin\AdminUserDetailResource;
use App\Http\Resources\Admin\AdminUserListResource;
use App\Models\User;
use App\Services\Admin\ModerationAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AdminUserController extends Controller
{
    public function __construct(
        protected ModerationAuditLogger $moderationAuditLogger,
    ) {}

    public function index(ListAdminUsersRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $users = User::query()
            ->with('roles:uuid,name')
            ->adminApplyFilters($validated)
            ->adminApplySorting($validated['sort_by'] ?? 'name', $validated['sort_direction'] ?? 'desc')
            ->paginate($request->integer('per_page', 20));

        return $this->respondList(
            data: AdminUserListResource::collection($users),
            meta: [
                ...$this->paginationMeta($users),
                'summary' => User::getAdminSummary(),
            ],
        );
    }

    public function show(User $user): JsonResponse
    {
        $user->load(['roles:uuid,name', 'profile'])
            ->loadCount(['proposals', 'votes', 'comments', 'items', 'reviewedProposals']);

        return $this->respondData(new AdminUserDetailResource($user));
    }

    public function ban(BanUserRequest $request, User $user, BanUserAction $action): JsonResponse
    {
        $banned = $action->execute(
            $user,
            $request->user(),
            $request->boolean('is_permanent'),
            $request->integer('days'),
            $request->input('reason'),
        );

        return $this->respondMutation('Usuario suspendido correctamente.', new AdminUserListResource($banned));
    }

    public function unban(Request $request, User $user): JsonResponse
    {
        $user->unban();

        $this->moderationAuditLogger->logUserBanChange($user, $request->user(), 'unban');

        return $this->respondMutation('Suspensión levantada correctamente.', new AdminUserListResource($user->fresh()));
    }

    public function revokeTokens(Request $request, User $user): JsonResponse
    {
        $admin = $request->user();

        if ($user->is($admin)) {
            throw ValidationException::withMessages(['user' => 'No puedes revocar tu propia sesión desde esta acción.']);
        }

        $revoked = $user->revokeAllSessions();

        $this->moderationAuditLogger->logUserBanChange($user, $admin, 'revoke_tokens', [
            'revoked_tokens' => $revoked,
        ]);

        return $this->respondMutation(
            'Sesiones del usuario eliminadas correctamente.',
            meta: ['revoked_tokens' => $revoked]
        );
    }
}
