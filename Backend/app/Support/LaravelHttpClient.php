<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * El cliente HTTP de Laravel para una librería que pide uno PSR-18: así Http::fake() también vale con ella.
 */
class LaravelHttpClient implements ClientInterface
{
    public function __construct(private readonly int $timeout) {}

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        return Http::timeout($this->timeout)
            ->withoutRedirecting()
            ->withHeaders($request->getHeaders())
            ->send($request->getMethod(), (string) $request->getUri(), ['body' => (string) $request->getBody()])
            ->toPsrResponse();
    }
}
