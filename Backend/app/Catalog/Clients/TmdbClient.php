<?php

namespace App\Catalog\Clients;

use App\Catalog\Clients\Concerns\ThrottlesRequests;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use SensitiveParameter;

/**
 * Cliente de TMDB (fuentes-externas §4): Bearer con el token v4, en es-ES, timeout, reintentos solo ante
 * 429/5xx y limitación a catalog.providers.tmdb.rate_per_second. El catálogo usa la API v3; las listas de una
 * cuenta, la v4 con el permiso de esa persona.
 */
final class TmdbClient
{
    use ThrottlesRequests;

    public const BASE_URL = 'https://api.themoviedb.org/3';

    public const ACCOUNT_BASE_URL = 'https://api.themoviedb.org/4';

    public const APPROVAL_URL = 'https://www.themoviedb.org/auth/access';

    public const LANGUAGE = 'es-ES';

    /**
     * GET a TMDB. No lanza por el estado HTTP: quien llama decide (un 404 = no existe, y no se reintenta).
     * Tras agotar los reintentos devuelve la última respuesta (429 o 5xx).
     *
     * @param  array<string, scalar>  $query  el idioma siempre es es-ES, aunque se pida otro
     *
     * @throws RuntimeException si falta TMDB_API_TOKEN
     * @throws ConnectionException si no hay conexión tras los reintentos
     */
    public function get(string $path, array $query = []): Response
    {
        return $this->request($path, ['language' => self::LANGUAGE] + $query);
    }

    /**
     * Como get(), en inglés. Solo para comparar títulos: nada de lo que devuelve se guarda en una ficha.
     *
     * @param  array<string, scalar>  $query
     */
    public function getInEnglish(string $path, array $query = []): Response
    {
        return $this->request($path, ['language' => 'en-US'] + $query);
    }

    /**
     * Pide permiso para leer una cuenta de TMDB. El request token no vale hasta que la persona lo aprueba en
     * APPROVAL_URL, que después la devuelve a $redirectTo.
     */
    public function createRequestToken(string $redirectTo): string
    {
        return $this->client($this->appToken(), self::ACCOUNT_BASE_URL)
            ->post('auth/request_token', ['redirect_to' => $redirectTo])
            ->throw()->json('request_token');
    }

    /**
     * Cambia un request token aprobado por el permiso de la cuenta.
     *
     * @return array{access_token: string, account_id: string}|null null si no se ha aprobado o ya no vale
     */
    public function createAccessToken(#[SensitiveParameter] string $requestToken): ?array
    {
        $response = $this->client($this->appToken(), self::ACCOUNT_BASE_URL)
            ->post('auth/access_token', ['request_token' => $requestToken]);

        return in_array($response->status(), [401, 422], true) ? null : $response->throw()->json();
    }

    /**
     * Retira el permiso de una cuenta. Con un 404 ya no existe y no queda nada que retirar; un 401 es un problema con el
     * token de Kudos, y el permiso puede seguir activo.
     */
    public function revokeAccessToken(#[SensitiveParameter] string $accessToken): void
    {
        $response = $this->client($this->appToken(), self::ACCOUNT_BASE_URL)
            ->delete('auth/access_token', ['access_token' => $accessToken]);

        if (! $response->notFound()) {
            $response->throw();
        }
    }

    /**
     * Una página de una lista de la cuenta que ha dado permiso.
     *
     * @param  string  $list  movie/rated, tv/rated, movie/watchlist o tv/watchlist
     */
    public function accountList(#[SensitiveParameter] string $accessToken, string $accountId, string $list, int $page): Response
    {
        return $this->client($accessToken, self::ACCOUNT_BASE_URL)
            ->get("account/{$accountId}/{$list}", ['language' => self::LANGUAGE, 'page' => $page]);
    }

    /** @param  array<string, scalar>  $query */
    private function request(string $path, array $query): Response
    {
        return $this->client($this->appToken(), self::BASE_URL)->get(ltrim($path, '/'), $query);
    }

    private function appToken(): string
    {
        $token = config('catalog.providers.tmdb.token');

        if (blank($token)) {
            throw new RuntimeException('Falta TMDB_API_TOKEN: lo da de alta el humano en Backend/.env.');
        }

        return $token;
    }

    private function client(#[SensitiveParameter] string $token, string $baseUrl): PendingRequest
    {
        return Http::catalog()
            ->baseUrl($baseUrl)
            ->withToken($token)
            ->beforeSending(fn () => $this->throttle(
                'catalog:tmdb',
                (int) config('catalog.providers.tmdb.rate_per_second', 20),
                1,
            ));
    }
}
