<?php

namespace App\Catalog\Clients;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Throwable;

/**
 * Cuándo y cuánto esperar para reintentar una petición a una fuente externa (fuentes-externas §1.5):
 * solo ante 429, 5xx o fallo de conexión (timeout incluido). Un 404 —ni ningún otro 4xx— no se reintenta.
 */
final class RetryPolicy
{
    /** Recibe $response->toException(), que puede ser null. */
    public static function shouldRetry(?Throwable $exception): bool
    {
        if ($exception instanceof ConnectionException) {
            return true;
        }

        if ($exception instanceof RequestException) {
            $status = $exception->response->status();

            return $status === 429 || $status >= 500;
        }

        return false;
    }

    /**
     * Espera antes del reintento: lineal (intento × catalog.http.retry_sleep_ms) o, si el servidor ha respondido
     * 429/503 con un Retry-After en segundos, esa espera si es mayor, acotada a catalog.http.retry_after_max_seconds.
     * Las fechas de Retry-After se ignoran. Recibe la excepción que Laravel pasa al calcular la espera.
     */
    public static function backoffMilliseconds(int $attempt, ?Throwable $exception = null): int
    {
        $linear = $attempt * (int) config('catalog.http.retry_sleep_ms', 500);

        if (! $exception instanceof RequestException || ! in_array($exception->response->status(), [429, 503], true)) {
            return $linear;
        }

        $header = trim($exception->response->header('Retry-After'));

        if (! ctype_digit($header) || (int) $header <= 0) {
            return $linear;
        }

        $seconds = min((int) $header, (int) config('catalog.http.retry_after_max_seconds', 10));

        return max($linear, $seconds * 1000);
    }
}
