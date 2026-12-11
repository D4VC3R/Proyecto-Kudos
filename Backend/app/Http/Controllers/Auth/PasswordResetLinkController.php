<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;

/**
 * Controlador API encargado de despachar los correos de recuperación de contraseña.
 */
class PasswordResetLinkController extends Controller
{
    /**
     * Envía un enlace de recuperación si el usuario existe.
     */
    public function store(ForgotPasswordRequest $request): JsonResponse
    {
        // La respuesta no depende del resultado: si cambiara con un correo inexistente o con una petición
        // repetida enseguida (throttled), cualquiera podría averiguar qué correos tienen cuenta.
        Password::sendResetLink(
            $request->only('email')
        );

        return $this->respondMutation('Si el correo existe en nuestro sistema, recibirás un enlace de restablecimiento en breve.', [
            'status' => __(Password::RESET_LINK_SENT),
        ]);
    }
}
