<?php

namespace App\Catalog\Clients;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use UnexpectedValueException;

/**
 * Cliente de NASA POWER (climatología de un punto, sin clave; fuentes-externas §4).
 */
final class NasaPowerClient
{
    use ThrottlesRequests;

    public const CLIMATOLOGY_URL = 'https://power.larc.nasa.gov/api/temporal/climatology/point';

    private const FAILURES_KEY = 'catalog:nasa-power:failures';

    /** Días de cada mes, para pasar la precipitación de mm al día a mm al mes. Febrero cuenta los bisiestos. */
    private const DAYS = [
        'JAN' => 31, 'FEB' => 28.25, 'MAR' => 31, 'APR' => 30, 'MAY' => 31, 'JUN' => 30,
        'JUL' => 31, 'AUG' => 31, 'SEP' => 30, 'OCT' => 31, 'NOV' => 30, 'DEC' => 31,
    ];

    /**
     * Temperatura media (°C) y precipitación (mm al mes) de cada mes, de enero a diciembre, o null si algún mes no tiene dato.
     *
     * @return array{temperatures: list<float>, precipitation: list<float>, period: string, version: string, accessed_on: string}|null
     *
     * @throws RequestException ante un 429/5xx persistente u otro estado de error
     * @throws ConnectionException si no hay conexión tras los reintentos
     * @throws UnexpectedValueException si cambian las unidades o el formato de la respuesta
     */
    public function climate(float $lat, float $lng): ?array
    {
        $limit = config('catalog.providers.nasa_power');

        try {
            $data = $this->throttledRequest('catalog:nasa-power', $limit['max_requests'], $limit['per_seconds'])
                ->withUserAgent(config('catalog.generic_user_agent'))
                ->get(self::CLIMATOLOGY_URL, [
                    'parameters' => 'T2M,PRECTOTCORR',
                    'community' => 'AG', // decide las unidades
                    'longitude' => $lng,
                    'latitude' => $lat,
                    'format' => 'JSON',
                ])
                ->throw()
                ->json();
        } catch (ConnectionException|RequestException $e) {
            $this->recordFailure($e);

            throw $e;
        }

        RateLimiter::clear(self::FAILURES_KEY);

        $monthly = fn (string $parameter): array => array_map(
            fn (string $month) => $data['properties']['parameter'][$parameter][$month] ?? null,
            array_keys(self::DAYS),
        );
        $temperatures = $monthly('T2M');
        $perDay = $monthly('PRECTOTCORR');
        $units = [$data['parameters']['T2M']['units'] ?? null, $data['parameters']['PRECTOTCORR']['units'] ?? null];
        $version = $data['header']['api']['version'] ?? null;
        $fillValue = $data['header']['fill_value'] ?? null;

        if ($units !== ['C', 'mm/day'] || in_array(null, [$version, $fillValue, ...$temperatures, ...$perDay], true)
            || preg_match('/\(January (\d{4}) - December (\d{4})\)/', $data['header']['range'] ?? '', $years) !== 1) {
            throw new UnexpectedValueException('NASA POWER ha cambiado las unidades o el formato de la climatología.');
        }

        // fill_value (-999) es la marca de «sin dato». Sin comparar tipos: llega como entero o con decimales.
        if (in_array($fillValue, [...$temperatures, ...$perDay])) {
            return null;
        }

        return [
            'temperatures' => array_map(fn (float $temperature) => round($temperature, 1), $temperatures),
            'precipitation' => array_map(fn (float $mm, float $days) => round($mm * $days, 1), $perDay, array_values(self::DAYS)),
            'period' => "{$years[1]}-{$years[2]}",
            'version' => $version,
            'accessed_on' => now()->toDateString(),
        ];
    }

    /** Tras varios fallos seguidos no conviene llamar durante un rato: cada intento ocuparía al worker hasta agotar los timeouts. */
    public function isPaused(): bool
    {
        return RateLimiter::tooManyAttempts(self::FAILURES_KEY, config('catalog.providers.nasa_power.max_consecutive_failures'));
    }

    private function recordFailure(ConnectionException|RequestException $e): void
    {
        // Un 4xx que no sea 429 es cosa de ese punto, no una caída.
        if (! RetryPolicy::shouldRetry($e)) {
            return;
        }

        $limit = config('catalog.providers.nasa_power');

        // Con la igualdad, el aviso sale una vez aunque otro worker falle después con la pausa ya empezada.
        if (RateLimiter::hit(self::FAILURES_KEY, $limit['pause_seconds']) === $limit['max_consecutive_failures']) {
            Log::warning('Catálogo: NASA POWER no responde; se deja de consultar durante un rato.', ['error' => $e->getMessage()]);
        }
    }
}
