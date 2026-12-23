<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\LoginRequest;
use App\Http\Resources\Account\MeResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Inicio y cierre de sesión. El frontend se autentica con la cookie de sesión de Sanctum; el login ya no
 * emite tokens Bearer.
 * Adaptado de la implementación nativa de Laravel Breeze.
 */
class AuthenticatedSessionController extends Controller
{
    /**
     * Autentica al usuario y abre su sesión. Responde con el usuario.
     *
     * @param  LoginRequest  $request  - La solicitud de inicio de sesión que contiene las credenciales del usuario.
     * @return JsonResponse - Respuesta JSON con el resultado de la petición.
     */
    public function store(LoginRequest $request): JsonResponse
    {
        try {
            // Si supera el Rate Limit, el propio Request lanzará un HTTP 429 automáticamente.
            $user = $request->authenticate();
        } catch (ValidationException $e) {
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
     * Cierra la sesión del dispositivo actual: su cookie de sesión o, si se autenticó con él, su token.
     */
    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();

        // Con la cookie, Sanctum pone un TransientToken, que no hay que borrar.
        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $user->tokens()->whereKey($token->getKey())->delete();
        }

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
