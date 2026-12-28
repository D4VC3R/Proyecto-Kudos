<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Recaller;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession as SanctumAuthenticateSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * Una sesión abierta con la cookie de «Recordarme» solo vale mientras el navegador conserve esa cookie y siga
 * siendo válida.
 *
 * Una petición enviada antes de cerrar sesión lleva todavía la cookie y, si se atiende después, abre otra sesión que
 * el cierre no conoce. Pero el cierre ya ha borrado la cookie del navegador, o la ha anulado al rotar remember_token,
 * así que esa sesión no llega a usarse.
 */
class AuthenticateSession extends SanctumAuthenticateSession
{
    private const VIA_REMEMBER = 'via_remember';

    public function handle(Request $request, Closure $next): Response
    {
        $guard = $this->auth->guard('web');
        $session = $request->session();

        if ($session->has(self::VIA_REMEMBER) && ! $this->hasValidRecaller($request)) {
            $session->invalidate();
            $session->regenerateToken();
            $guard->forgetUser();
        }

        if ($guard->check() && $guard->viaRemember()) {
            $session->put(self::VIA_REMEMBER, true);
        }

        return parent::handle($request, $next);
    }

    private function hasValidRecaller(Request $request): bool
    {
        $guard = $this->auth->guard('web');
        $recaller = new Recaller($request->cookies->get($guard->getRecallerName()));

        return $recaller->valid()
            && hash_equals((string) $guard->user()?->getRememberToken(), $recaller->token());
    }
}
