<?php

namespace App\Http\Middleware;

use App\Support\ApiError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rechaza a las cuentas suspendidas. Sin sesión deja pasar.
 */
class EnsureUserIsNotBanned
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user?->isCurrentlyBanned()) {
            return $next($request);
        }

        return ApiError::response('forbidden', 'Tu cuenta esta suspendida y no puede acceder a esta funcionalidad.', 403, [
            'banned_until' => $user->banned_until?->toIso8601String(),
            'ban_reason' => $user->ban_reason,
        ]);
    }
}
