<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\LoginRequest;
use App\Http\Requests\Account\LogoutRequest;
use App\Http\Resources\Account\MeResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Inicio y cierre de sesión, con la cookie de sesión de Sanctum.
 */
class AuthenticatedSessionController extends Controller
{
    /**
     * Autentica al usuario y abre su sesión. Responde con el usuario.
     */
    public function store(LoginRequest $request): JsonResponse
    {
        try {
            // Si supera el Rate Limit, el propio Request lanzará un HTTP 429 automáticamente.
            $user = $request->authenticate();
        } catch (ValidationException) {
            return $this->respondError(
                code: 'unauthenticated',
                message: 'Credenciales inválidas.',
                status: 401,
            );
        }

        if ($user->isCurrentlyBanned()) {
            return $this->respondError(
                code: 'forbidden',
                message: 'Tu cuenta está suspendida y no puedes iniciar sesión.',
                details: [
                    'banned_until' => $user->banned_until?->toIso8601String(),
                    'ban_reason' => $user->ban_reason,
                ],
                status: 403,
            );
        }

        // Id de sesión nuevo tras el login (contra la fijación de sesión). Una petición que no viene del
        // frontend (SANCTUM_STATEFUL_DOMAINS) no tiene sesión: comprueba las credenciales, pero no queda dentro.
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return $this->respondData([
            'status' => 'success',
            'user' => new MeResource($user),
        ]);
    }

    /**
     * Cierra la sesión del dispositivo actual, que deja de recibir avisos push si indica su `push_endpoint`.
     */
    public function destroy(LogoutRequest $request): JsonResponse
    {
        $request->user()->pushSubscriptions()->where('endpoint', $request->validated('push_endpoint'))->delete();
        $this->endCurrentSession($request);

        return $this->respondMutation('Sesión cerrada con éxito.');
    }

    /**
     * Cierra todas las sesiones del usuario, en todos los dispositivos, también la actual.
     */
    public function destroyAll(Request $request): JsonResponse
    {
        $request->user()->revokeAllSessions();
        $this->endCurrentSession($request);

        return $this->respondMutation('Sesión cerrada en todos los dispositivos.');
    }
}
