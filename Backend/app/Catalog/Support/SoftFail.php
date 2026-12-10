<?php

namespace App\Catalog\Support;

use DateTimeInterface;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

/**
 * Fallos "blandos" de las fuentes externas: se captura el error de la fuente (HTTP, conexión o respuesta
 * inesperada) y se sigue sin ese dato, sin ocultar nunca una petición que los tests no han falseado.
 */
final class SoftFail
{
    /**
     * Ejecuta $callback; si la fuente falla, devuelve lo que dé $onFailure. Un InvalidArgumentException
     * (un bug del llamador, no de la fuente) no se captura.
     */
    public static function attempt(callable $callback, callable $onFailure): mixed
    {
        try {
            return $callback();
        } catch (StrayRequestException $e) {
            // En los tests, una petición sin falsear no se oculta como fallo de la fuente.
            throw $e;
        } catch (HttpClientException|RuntimeException $e) {
            return $onFailure($e);
        }
    }

    /**
     * Ejecuta $callback; si falla (también por un argumento no válido), deja un aviso en el log, si se da, y devuelve null.
     *
     * @param  array<string, mixed>  $context
     */
    public static function orNull(callable $callback, ?string $warning = null, array $context = []): mixed
    {
        try {
            return $callback();
        } catch (StrayRequestException $e) {
            // En los tests, una petición sin falsear no se oculta como fallo de la fuente.
            throw $e;
        } catch (HttpClientException|RuntimeException|InvalidArgumentException $e) {
            if ($warning !== null) {
                Log::warning($warning, [...$context, 'error' => $e->getMessage()]);
            }

            return null;
        }
    }

    /**
     * Cache::remember() que también guarda null ("no existe"): el valor va envuelto en ['value' => …], porque
     * Cache::remember() no cachea un null. Un fallo no se cachea, así que el siguiente intento lo reintenta.
     */
    public static function rememberNullable(string $key, callable $callback, ?DateTimeInterface $ttl = null): mixed
    {
        return Cache::remember($key, $ttl ?? self::ttl(), fn () => ['value' => $callback()])['value'];
    }

    /** Guarda un valor, null incluido, con el mismo envoltorio que rememberNullable(). */
    public static function putNullable(string $key, mixed $value, ?DateTimeInterface $ttl = null): void
    {
        Cache::put($key, ['value' => $value], $ttl ?? self::ttl());
    }

    private static function ttl(): DateTimeInterface
    {
        return now()->addDays((int) config('catalog.providers.wikimedia.cache_days', 7));
    }
}
