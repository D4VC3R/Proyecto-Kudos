<?php

namespace App\Catalog\Clients;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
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
        $linear = $attempt * config('catalog.http.retry_sleep_ms');

        if (! $exception instanceof RequestException || ! in_array($exception->response->status(), [429, 503], true)) {
            return $linear;
        }

        $seconds = min(self::retryAfterSeconds($exception->response) ?? 0, config('catalog.http.retry_after_max_seconds'));

        return max($linear, $seconds * 1000);
    }

    /** Segundos de la cabecera Retry-After si son un entero positivo; null en cualquier otro caso (p. ej. una fecha). */
    public static function retryAfterSeconds(Response $response): ?int
    {
        $header = trim($response->header('Retry-After'));

        return ctype_digit($header) && (int) $header > 0 ? (int) $header : null;
    }
}
