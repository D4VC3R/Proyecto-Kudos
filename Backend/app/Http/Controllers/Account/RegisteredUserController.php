<?php

namespace App\Http\Controllers\Account;

use App\Actions\Account\RegisterUserAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\RegisterRequest;
use App\Http\Resources\Account\RegisteredUserResource;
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
        [$user, $recoveryCode] = $action->execute($request->validated());

        return $this->respondMutation(
            message: 'Usuario creado correctamente.',
            data: new RegisteredUserResource($user, $recoveryCode),
            status: 201,
        );
    }
}
