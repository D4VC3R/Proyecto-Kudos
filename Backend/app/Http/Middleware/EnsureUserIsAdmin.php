<?php

namespace App\Http\Middleware;

use App\Support\ApiError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Solo deja pasar a la administración. Va siempre detrás de `auth:sanctum`.
 */
class EnsureUserIsAdmin
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $request->user()->hasRole('admin')
            ? $next($request)
            : ApiError::response('forbidden', 'Acceso denegado, se necesitan permisos de administrador para esta acción.', 403);
    }
}
