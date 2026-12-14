<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\MeResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Inicio y cierre de sesión. El frontend se autentica con la cookie de sesión de Sanctum; mientras dura
 * la transición, el login también emite un token Bearer y el cierre revoca los dos.
 * Adaptado de la implementación nativa de Laravel Breeze.
 */
class AuthenticatedSessionController extends Controller
{
    /**
     * Autentica al usuario, abre su sesión y crea un token de acceso. Responde con el usuario y el token.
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

        // Id de sesión nuevo tras el login (contra la fijación de sesión). Sin sesión si la petición no
        // viene del frontend (SANCTUM_STATEFUL_DOMAINS): entonces solo vale el token.
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return $this->respondData([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'status' => 'success',
            'user' => new MeResource($user),
        ]);
    }

    /**
     * Cierra la sesión del dispositivo actual: su cookie de sesión y, si llegó con él, su token.
     */
    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();

        // Con la cookie, Sanctum pone un TransientToken aunque llegue también el Bearer, como lo envía el
        // frontend durante la transición: ese token se busca aparte para no dejarlo vivo.
        $token = $user->currentAccessToken();
        if (! $token instanceof PersonalAccessToken && $request->bearerToken() !== null) {
            $token = PersonalAccessToken::findToken($request->bearerToken());
        }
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
