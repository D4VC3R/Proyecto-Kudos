<?php

namespace App\Http\Controllers\Auth;

use App\Actions\RegisterUserAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\RegisteredUserResource;
use Illuminate\Http\JsonResponse;

/**
 * Orquesta el alta de nuevos usuarios en el sistema.
 */
class RegisteredUserController extends Controller
{
    /**
     * POST /api/register: crea la cuenta con su rol base y su perfil, y devuelve su código de recuperación.
     */
    public function store(RegisterRequest $request, RegisterUserAction $action): JsonResponse
    {
        $user = $action->execute($request->validated());

        return $this->respondMutation(
            message: 'Usuario creado correctamente.',
            data: new RegisteredUserResource($user, $user->issueRecoveryCode()),
            status: 201,
        );
    }
}
