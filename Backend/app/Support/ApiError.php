<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

/**
 * Formato de error de la API: {"error": {"code", "message", "details?"}}.
 */
class ApiError
{
    /**
     * @param  array<string, mixed>|null  $details  Si está vacío, no sale en la respuesta.
     * @param  array<string, mixed>  $headers
     */
    public static function response(string $code, string $message, int $status, ?array $details = null, array $headers = []): JsonResponse
    {
        $error = ['code' => $code, 'message' => $message];

        if ($details) {
            $error['details'] = $details;
        }

        return response()->json(['error' => $error], $status, $headers);
    }
}
