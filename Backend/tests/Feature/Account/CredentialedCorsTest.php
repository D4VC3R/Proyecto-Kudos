<?php

namespace Tests\Feature\Account;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * CORS con credenciales para el frontend, que se autentica con la cookie de sesión.
 */
class CredentialedCorsTest extends TestCase
{
    use RefreshDatabase;

    private const FRONTEND = 'https://kudos.test';

    protected function setUp(): void
    {
        parent::setUp();

        // El frontend es además un dominio stateful, como en producción: sus peticiones pasan por la
        // sesión y el CSRF.
        config([
            'cors.allowed_origins' => [self::FRONTEND],
            'sanctum.stateful' => ['kudos.test'],
        ]);
    }

    public function test_el_preflight_admite_credenciales_del_frontend(): void
    {
        $response = $this->call('OPTIONS', '/api/login', [], [], [], [
            'HTTP_ORIGIN' => self::FRONTEND,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type,x-xsrf-token',
        ]);

        $response->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', self::FRONTEND)
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_la_respuesta_admite_credenciales_del_frontend(): void
    {
        $this->withHeader('Origin', self::FRONTEND)
            ->getJson('/api/legal')
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', self::FRONTEND)
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_un_origen_no_listado_no_recibe_permiso(): void
    {
        $response = $this->withHeader('Origin', 'https://otra.test')
            ->getJson('/api/legal')
            ->assertOk();

        // Con un único origen permitido la cabecera lo nombra siempre a él, así que el navegador rechaza los demás.
        $this->assertNotSame('https://otra.test', $response->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_el_login_desde_el_frontend_responde_con_las_cookies_y_sin_token(): void
    {
        User::factory()->create(['email' => 'ana@kudos.test']);
        $headers = ['Origin' => self::FRONTEND, 'Referer' => self::FRONTEND.'/'];

        $login = $this->withHeaders($headers)
            ->postJson('/api/login', ['username' => 'ana@kudos.test', 'password' => 'password'])
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', self::FRONTEND)
            ->assertHeader('Access-Control-Allow-Credentials', 'true')
            ->assertJsonMissingPath('data.access_token');

        // Con statefulApi() el login desde el frontend abre sesión: cookie de sesión y XSRF-TOKEN. Los tests
        // de Laravel se saltan el CSRF, así que el 419 de un frontend sin la cookie no se ve aquí: lo cubre
        // el frontend, que la pide al arrancar.
        $cookies = collect($login->headers->getCookies())->map->getName();
        $this->assertContains(config('session.cookie'), $cookies);
        $this->assertContains('XSRF-TOKEN', $cookies);
    }
}
