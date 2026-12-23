<?php

namespace App\Catalog\Clients;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Lo común a los clientes de Wikimedia (Wikidata, Wikipedia y Commons): la petición a la API de MediaWiki, con su
 * comprobación de errores, y una sola clave del RateLimiter, para que ninguno agote la cuota por su cuenta.
 */
trait UsesWikimediaQuota
{
    use ThrottlesRequests;

    protected function throttleWikimedia(): void
    {
        $this->throttle('catalog:wikimedia', (int) config('catalog.providers.wikimedia.rate_per_minute', 150), 60);
    }

    private function request(): PendingRequest
    {
        return Http::catalog()->beforeSending(fn () => $this->throttleWikimedia());
    }

    /**
     * Petición a la API de MediaWiki: el JSON de la respuesta, o null si lo que se pide no existe.
     * MediaWiki responde algunos errores (`maxlag`, `ratelimited`…) con HTTP 200 y la clave `error`.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>|null
     *
     * @throws RequestException ante un 429/5xx persistente
     * @throws RuntimeException si la API devuelve un error
     */
    private function mediaWiki(string $url, array $query): ?array
    {
        $response = $this->request()->get($url, [...$query, 'format' => 'json']);

        if ($response->notFound() || $response->json('error.code') === 'no-such-entity') {
            return null;
        }

        $response->throw();

        if ($response->json('error') !== null) {
            throw new RuntimeException("{$url} devolvió un error: ".$response->json('error.code'));
        }

        return (array) $response->json();
    }

    /** Título de una página para su URL: codifica también `/`, paréntesis y tildes. */
    private static function encodeTitle(string $title): string
    {
        return rawurlencode(str_replace(' ', '_', $title));
    }
}
