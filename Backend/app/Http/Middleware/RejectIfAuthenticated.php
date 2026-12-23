<?php

namespace App\Http\Middleware;

use App\Support\ApiError;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sustituye al middleware 'guest' de Laravel (RedirectIfAuthenticated) en las rutas de invitado de la API.
 * Con la cookie de sesión, el login o el alta pueden llegar con una sesión ya abierta, y el 302 hacia
 * la portada del framework no lo entiende la SPA: aquí la respuesta es un 409 en el formato de errores.
 */
class RejectIfAuthenticated
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return Auth::check()
            ? ApiError::response('already_authenticated', 'Ya tienes una sesión abierta.', 409)
            : $next($request);
    }
}
