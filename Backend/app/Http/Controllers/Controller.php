<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\ApiError;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\Auth;

/**
 * Controlador base para la API.
 * Proporciona métodos comunes para formatear respuestas JSON de error, datos, mutaciones y listas,
 * y para cerrar la sesión de la petición en curso.
 */
abstract class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests;

    /**
     * Formatea una respuesta JSON de error.
     *
     * @param  string  $code  Código de error específico de la aplicación.
     * @param  string  $message  Mensaje de error descriptivo.
     * @param  array|null  $details  Información adicional sobre el error (opcional).
     * @param  int  $status  Código HTTP para la respuesta (por defecto 400).
     * @return JsonResponse Respuesta JSON con la estructura de error.
     */
    protected function respondError(string $code, string $message, ?array $details = null, int $status = 400): JsonResponse
    {
        return ApiError::response($code, $message, $status, $details);
    }

    /**
     * Formatea una respuesta JSON con datos.
     *
     * @param  mixed  $data  Los datos a incluir en la respuesta.
     * @param  array  $meta  Información adicional sobre los datos (opcional).
     * @param  int  $status  Código HTTP para la respuesta (por defecto 200).
     * @return JsonResponse Respuesta JSON con la estructura de datos.
     */
    protected function respondData(mixed $data, array $meta = [], int $status = 200): JsonResponse
    {
        $payload = ['data' => $data];

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $status);
    }

    /**
     * Formatea una respuesta JSON para mutaciones (creación, actualización, eliminación).
     *
     * @param  string  $message  Mensaje descriptivo de la operación realizada.
     * @param  mixed  $data  Los datos resultantes de la mutación (opcional).
     * @param  array  $meta  Información adicional sobre la mutación (opcional).
     * @param  int  $status  Código HTTP para la respuesta (por defecto 200).
     * @return JsonResponse Respuesta JSON con la estructura de mutación.
     */
    protected function respondMutation(string $message, mixed $data = null, array $meta = [], int $status = 200): JsonResponse
    {
        $payload = ['message' => $message];

        if ($data !== null) {
            $payload['data'] = $data;
        }

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $status);
    }

    /**
     * Formatea una respuesta JSON para listas de recursos, incluyendo paginación.
     *
     * @param  mixed  $data  Los datos de la lista a incluir en la respuesta.
     * @param  array  $meta  Información adicional sobre la lista (por ejemplo, detalles de paginación).
     * @param  array  $links  Enlaces relacionados con la lista (por ejemplo, enlaces de paginación).
     * @param  int  $status  Código HTTP para la respuesta (por defecto 200).
     * @return JsonResponse Respuesta JSON con la estructura de lista.
     */
    protected function respondList(mixed $data, array $meta = [], array $links = [], int $status = 200): JsonResponse
    {
        $payload = ['data' => $data];

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        if ($links !== []) {
            $payload['links'] = $links;
        }

        return response()->json($payload, $status);
    }

    /**
     * Metadatos de paginación comunes de las listas con total (los que lee el frontend en `meta`).
     *
     * @param  LengthAwarePaginator  $paginator  Paginador ya resuelto con `paginate()`.
     * @return array{current_page: int, last_page: int, per_page: int, total: int}
     */
    protected function paginationMeta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }

    /**
     * Kudos ganados con la petición, para las respuestas de las acciones que tienen recompensa.
     *
     * @param  list<array{reason: string, label: string, kudos_amount: int}>  $rewards
     * @return array{total_kudos: int, kudos_awarded: int, kudos_rewards: list<array{reason: string, label: string, kudos_amount: int}>}
     */
    protected function kudosMeta(User $user, array $rewards): array
    {
        return [
            // El total cambia con un UPDATE en la base de datos: el modelo cargado con la petición está desfasado.
            'total_kudos' => $user->refresh()->total_kudos,
            'kudos_awarded' => array_sum(array_column($rewards, 'kudos_amount')),
            'kudos_rewards' => $rewards,
        ];
    }

    /**
     * Cierra la sesión de cookie de la petición en curso: saca al usuario, borra la cookie de "Recordarme"
     * del navegador, invalida la sesión (borra su fila y le da un id nuevo) y cambia el token CSRF.
     * No rota remember_token, así que el "Recordarme" de otros dispositivos sigue valiendo.
     * Una petición que no viene del frontend (SANCTUM_STATEFUL_DOMAINS) no tiene sesión.
     */
    protected function endCurrentSession(Request $request): void
    {
        Auth::guard('web')->logoutCurrentDevice();
        // El guard 'sanctum' guarda el usuario de la petición, y la sesión nueva saldría a su nombre:
        // DatabaseSessionHandler rellena el user_id de la fila con el guard por defecto.
        Auth::guard('sanctum')->forgetUser();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }
}
