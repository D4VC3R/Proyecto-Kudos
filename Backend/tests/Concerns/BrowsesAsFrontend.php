<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * Peticiones como las del navegador con el frontend: desde un dominio stateful de Sanctum, con las
 * cookies de sesión y de "Recordarme" que guarda cada dispositivo en su "tarro" ($jar).
 *
 * Entre petición y petición se olvidan los guards, la sesión en memoria y las cookies en cola: en los
 * tests la aplicación no se reconstruye, el Store de la sesión conserva sus datos aunque llegue otra
 * cookie y la cola de cookies no se vacía, así que lo de la petición anterior taparía los fallos.
 */
trait BrowsesAsFrontend
{
    protected const FRONTEND = 'https://kudos.test';

    /**
     * Las peticiones del frontend usan la sesión y las sesiones van a la tabla `sessions`, como en producción.
     */
    protected function setUpFrontendSession(): void
    {
        config([
            'cors.allowed_origins' => [self::FRONTEND],
            'sanctum.stateful' => ['kudos.test'],
            'session.driver' => 'database',
        ]);
    }

    /**
     * Hace una petición desde el frontend con las cookies del dispositivo y guarda en $jar las que devuelve.
     *
     * @param  array<string, string>  $jar  Cookies del dispositivo (sin cifrar), por nombre.
     * @param  array<string, string>  $headers  Cabeceras de esta petición (por ejemplo, el Bearer).
     */
    protected function browse(string $method, string $uri, array &$jar, array $data = [], array $headers = []): TestResponse
    {
        $this->forgetRequestState();

        $response = $this->withCredentials()
            ->withCookies($jar)
            ->withHeaders(['Origin' => self::FRONTEND, 'Referer' => self::FRONTEND.'/', ...$headers])
            ->json($method, $uri, $data);

        foreach ([config('session.cookie'), $this->recallerName()] as $name) {
            $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === $name);

            if ($cookie === null) {
                continue;
            }

            if ($cookie->isCleared()) {
                unset($jar[$name]);
            } else {
                $jar[$name] = $response->getCookie($name)->getValue();
            }
        }

        $this->forgetRequestState();

        return $response;
    }

    /**
     * Inicia sesión desde el frontend y devuelve las cookies del dispositivo.
     *
     * @return array<string, string>
     */
    protected function loginFromFrontend(string $email, bool $remember = false): array
    {
        $jar = [];
        $this->browse('POST', '/api/login', $jar, ['email' => $email, 'password' => 'password', 'remember' => $remember])
            ->assertOk();

        return $jar;
    }

    /** Nombre de la cookie de "Recordarme" del guard 'web'. */
    protected function recallerName(): string
    {
        return Auth::guard('web')->getRecallerName();
    }

    /** Filas de `sessions` de un usuario. */
    protected function sessionRowsOf(string $userId): int
    {
        return DB::table('sessions')->where('user_id', $userId)->count();
    }

    /**
     * Comprueba que las cookies del dispositivo ya no abren sesión: ni todas juntas ni la de "Recordarme"
     * sola, que es lo que enviaría el navegador cuando caduque la sesión.
     *
     * @param  array<string, string>  $jar
     */
    protected function assertDeviceLoggedOut(array $jar): void
    {
        $this->browse('GET', '/api/profile/minimal', $jar)->assertUnauthorized();

        if (isset($jar[$this->recallerName()])) {
            $recallerOnly = [$this->recallerName() => $jar[$this->recallerName()]];
            $this->browse('GET', '/api/profile/minimal', $recallerOnly)->assertUnauthorized();
        }
    }

    private function forgetRequestState(): void
    {
        $this->defaultCookies = [];
        $this->withCredentials = false;
        $this->flushHeaders();

        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->app['cookie']->flushQueuedCookies();
    }
}
