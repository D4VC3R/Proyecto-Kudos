<?php

namespace App\Http\Controllers\Account;

use App\Actions\Account\RegisterUserAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\RegisterRequest;
use App\Http\Resources\Account\RegisteredUserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Orquesta el alta de nuevos usuarios en el sistema.
 */
class RegisteredUserController extends Controller
{
    /**
     * POST /api/register: crea la cuenta con su rol base y su perfil, abre su sesión y devuelve su código de recuperación.
     */
    public function store(RegisterRequest $request, RegisterUserAction $action): JsonResponse
    {
        [$user, $recoveryCode] = $action->execute($request->validated());

        // Como en el login, solo una petición del frontend tiene sesión. `login` le da un id nuevo.
        if ($request->hasSession()) {
            Auth::guard('web')->login($user);
        }

        return $this->respondMutation(
            message: 'Usuario creado correctamente.',
            data: new RegisteredUserResource($user, $recoveryCode),
            status: 201,
        );
    }
}
