<?php

namespace App\Catalog\Clients;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use UnexpectedValueException;

/**
 * Cliente de NASA POWER (climatología de un punto, sin clave; fuentes-externas §4).
 */
final class NasaPowerClient
{
    use ThrottlesRequests;

    public const CLIMATOLOGY_URL = 'https://power.larc.nasa.gov/api/temporal/climatology/point';

    /** Días de cada mes, para pasar la precipitación de mm al día a mm al mes. Febrero cuenta los bisiestos. */
    private const DAYS = [
        'JAN' => 31, 'FEB' => 28.25, 'MAR' => 31, 'APR' => 30, 'MAY' => 31, 'JUN' => 30,
        'JUL' => 31, 'AUG' => 31, 'SEP' => 30, 'OCT' => 31, 'NOV' => 30, 'DEC' => 31,
    ];

    /**
     * Temperatura media (°C) y precipitación (mm al mes) de cada mes, de enero a diciembre, o null si falta algún mes.
     *
     * @return array{temperatures: list<float>, precipitation: list<float>, period: string, version: string}|null
     *
     * @throws RequestException ante un 429/5xx persistente u otro estado de error
     * @throws ConnectionException si no hay conexión tras los reintentos
     * @throws UnexpectedValueException si cambian las unidades o el formato de la respuesta
     */
    public function climate(float $lat, float $lng): ?array
    {
        $limit = config('catalog.providers.nasa_power');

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

        $units = [$data['parameters']['T2M']['units'] ?? null, $data['parameters']['PRECTOTCORR']['units'] ?? null];
        $version = $data['header']['api']['version'] ?? null;

        if ($units !== ['C', 'mm/day'] || ! is_string($version)
            || preg_match('/\(January (\d{4}) - December (\d{4})\)/', $data['header']['range'] ?? '', $years) !== 1) {
            throw new UnexpectedValueException('NASA POWER ha cambiado las unidades o el formato de la climatología.');
        }

        $temperatures = [];
        $precipitation = [];

        foreach (self::DAYS as $month => $days) {
            $temperature = $data['properties']['parameter']['T2M'][$month] ?? null;
            $perDay = $data['properties']['parameter']['PRECTOTCORR'][$month] ?? null;

            // fill_value (-999) es la marca de «sin dato». Sin comparar tipos: llega como entero o con decimales.
            if ($temperature === null || $perDay === null || in_array($data['header']['fill_value'], [$temperature, $perDay])) {
                return null;
            }

            $temperatures[] = round($temperature, 1);
            $precipitation[] = round($perDay * $days, 1);
        }

        return [
            'temperatures' => $temperatures,
            'precipitation' => $precipitation,
            'period' => "{$years[1]}-{$years[2]}",
            'version' => $version,
        ];
    }
}
