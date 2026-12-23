<?php

use App\Http\Middleware\AuthenticateOptionally;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserIsNotBanned;
use App\Http\Middleware\RejectIfAuthenticated;
use App\Providers\MediaServiceProvider;
use App\Support\ApiError;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Configura y crea la aplicación Laravel.
 *
 * @return Application La instancia de la aplicación configurada.
 */

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        // Las peticiones de los dominios de SANCTUM_STATEFUL_DOMAINS se autentican con la cookie de sesión
        // y pasan por el CSRF. Las demás no tienen sesión, y la API ya no emite tokens Bearer.
        $middleware->statefulApi();

        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'auth.optional' => AuthenticateOptionally::class,
            'not_banned' => EnsureUserIsNotBanned::class,
            'guest' => RejectIfAuthenticated::class,
        ]);

    })
    ->withProviders([
        MediaServiceProvider::class,
    ])
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (AuthenticationException $e, $request) {
            if ($request->expectsJson()) {
                return ApiError::response('unauthenticated', 'Debes iniciar sesión para acceder a esta funcionalidad.', 401);
            }
        });

        $exceptions->render(function (ValidationException $e, $request) {
            if ($request->expectsJson()) {
                // El primer mensaje de error se muestra directamente al usuario en lugar del genérico.
                $message = collect($e->errors())->flatten()->first() ?: 'La solicitud contiene errores de validación.';

                return ApiError::response('validation_error', $message, 422, $e->errors());
            }
        });

        // Laravel convierte ModelNotFoundException en NotFoundHttpException antes de llegar a estos
        // callbacks (Handler::prepareException), así que un 404 de modelo se reconoce por la excepción previa.
        $exceptions->render(function (NotFoundHttpException $e, $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            $previous = $e->getPrevious();

            if (! $previous instanceof ModelNotFoundException) {
                return ApiError::response('route_not_found', 'La ruta solicitada no existe.', 404);
            }

            return ApiError::response('not_found', match (class_basename($previous->getModel())) {
                'Category' => 'La categoría no existe.',
                'Conversation' => 'La conversación no existe.',
                'DatabaseNotification' => 'La notificación no existe.',
                'Item' => 'El ítem no existe.',
                'ItemComment' => 'El comentario no existe.',
                'ListItem' => 'El ítem no está en la lista.',
                'Message' => 'El mensaje no existe.',
                'Proposal' => 'La propuesta no existe.',
                'Report' => 'El reporte no existe.',
                'User' => 'El usuario no existe.',
                'UserList' => 'La lista no existe.',
                'Vote' => 'El voto no existe.',
                'VoteImport' => 'La importación no existe.',
                default => 'El recurso no existe.',
            }, 404);
        });

        $exceptions->render(function (HttpExceptionInterface $e, $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            return match ($e->getStatusCode()) {
                403 => ApiError::response('forbidden', 'No tienes permisos para realizar esta acción.', 403),
                // 404 de una policy (Response::denyAsNotFound): mismo formato que un 404 de modelo.
                404 => ApiError::response('not_found', $e->getMessage() ?: 'El recurso no existe.', 404),
                405 => ApiError::response('method_not_allowed', 'El método HTTP no está permitido en esta ruta.', 405, headers: $e->getHeaders()),
                409 => ApiError::response('conflict', $e->getMessage() ?: 'La solicitud entra en conflicto con el estado actual del recurso.', 409),
                422 => ApiError::response('validation_error', $e->getMessage() ?: 'La solicitud contiene errores de validación.', 422),
                // El throttle sin nombre trae el texto en inglés del framework; los demás 429 traen el suyo.
                429 => ApiError::response(
                    'too_many_requests',
                    ($e instanceof ThrottleRequestsException ? '' : $e->getMessage()) ?: 'Has hecho demasiadas peticiones. Espera un momento y vuelve a intentarlo.',
                    429,
                    headers: $e->getHeaders(),
                ),
                default => null,
            };
        });

        // Último recurso: cualquier excepción sin respuesta propia sale como 500 con el formato de la API.
        // Fuera de local y testing no se devuelve nada interno (clase, mensaje, fichero ni traza).
        $exceptions->render(function (Throwable $e, $request) {
            if (! $request->expectsJson()
                || $e instanceof HttpResponseException
                || ($e instanceof HttpExceptionInterface && $e->getStatusCode() !== 500)) {
                return null;
            }

            $details = app()->environment('local', 'testing') ? [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ] : null;

            return ApiError::response('server_error', 'Ha ocurrido un error inesperado. Inténtalo de nuevo más tarde.', 500, $details);
        });
    })->create();
