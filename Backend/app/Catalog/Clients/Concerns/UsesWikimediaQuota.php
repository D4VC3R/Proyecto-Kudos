<?php

namespace App\Catalog\Clients\Concerns;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * La cuota de peticiones compartida por todos los servicios de Wikimedia (Wikidata, Wikipedia y Commons):
 * una sola clave del RateLimiter, para que ninguno la agote por su cuenta.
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
}
