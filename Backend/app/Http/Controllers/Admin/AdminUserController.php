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

/*
 * Controlador para manejar las peticiones de administración de usuarios.
 * Se encarga de listar usuarios, mostrar detalles, banear/desbanear y revocar tokens.
 * En el modelo de User se han implementado scopes específicos para filtrar y ordenar usuarios.
 */
class AdminUserController extends Controller
{
    public function __construct(
        protected ModerationAuditLogger $moderationAuditLogger,
    ) {}

    public function index(ListAdminUsersRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $perPage = (int) ($validated['per_page'] ?? 20);

        // Uso directo del modelo con los scopes limpios
        $users = User::query()
            ->with('roles:uuid,name')
            ->adminApplyFilters($validated)
            ->adminApplySorting($validated)
            ->paginate(min(max($perPage, 1), 100));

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
        // Eloquent Route Model Binding ya nos garantiza que el usuario existe
        $user->loadAdminDetails();

        return $this->respondData(new AdminUserDetailResource($user));
    }

    public function ban(BanUserRequest $request, User $user, BanUserAction $action): JsonResponse
    {
        $isPermanent = (bool) $request->boolean('is_permanent');
        $days = $request->integer('days');
        $reason = (string) $request->input('reason');

        $banned = $action->execute($user, $request->user(), $isPermanent, $days, $reason);

        return $this->respondMutation('Usuario baneado correctamente.', new AdminUserListResource($banned));
    }

    public function unban(Request $request, User $user): JsonResponse
    {
        $admin = $request->user();

        $user->unban();

        $this->moderationAuditLogger->logUserBanChange($user, $admin, 'unban');

        return $this->respondMutation('Usuario desbaneado correctamente.', new AdminUserListResource($user->fresh()));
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
