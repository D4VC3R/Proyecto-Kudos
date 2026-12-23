<?php

namespace App\Http\Controllers\Account;

use App\Actions\Account\RecoverAccountAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\RecoverAccountRequest;
use Illuminate\Http\JsonResponse;

/**
 * Recuperación de una cuenta con su código, sin correo.
 */
class RecoverAccountController extends Controller
{
    /**
     * POST /api/recover: cambia la contraseña y devuelve el código nuevo. No abre sesión, así que una cuenta
     * suspendida lo sigue estando.
     */
    public function store(RecoverAccountRequest $request, RecoverAccountAction $action): JsonResponse
    {
        $code = $action->execute($request->validated('username'), $request->validated('recovery_code'), $request->validated('password'));

        return $this->respondMutation('Contraseña cambiada. Ya puedes iniciar sesión con ella.', ['recovery_code' => $code]);
    }
}
