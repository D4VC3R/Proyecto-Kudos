<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * CORS con credenciales y el token Bearer conviven: la API admite la cookie de sesión del
 * frontend sin haber activado todavía las sesiones, así que el Bearer sigue funcionando igual.
 */
class CredentialedCorsTest extends TestCase
{
    use RefreshDatabase;

    private const FRONTEND = 'https://kudos.test';

    protected function setUp(): void
    {
        parent::setUp();

        // El frontend es además un dominio stateful, como en producción: si la API usara ya las
        // sesiones, sus peticiones pasarían por el CSRF aunque llevaran el Bearer.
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

    public function test_el_bearer_sigue_funcionando_desde_el_frontend_sin_sesion_ni_csrf(): void
    {
        User::factory()->create(['email' => 'ana@kudos.test']);
        $headers = ['Origin' => self::FRONTEND, 'Referer' => self::FRONTEND.'/'];

        $login = $this->withHeaders($headers)
            ->postJson('/api/login', ['email' => 'ana@kudos.test', 'password' => 'password'])
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
        $token = $login->json('data.access_token');

        // Sin statefulApi() la API no abre sesión: ni cookie de sesión ni XSRF-TOKEN. Es lo que hay que
        // comprobar, porque los tests de Laravel se saltan el CSRF y no verían el 419 que recibiría el navegador.
        $this->assertEmpty($login->headers->getCookies());

        $this->withHeaders($headers)->withToken($token)
            ->getJson('/api/profile/minimal')
            ->assertOk()
            ->assertJsonPath('data.name', $login->json('data.user.name'));

        // Las escrituras con el Bearer también siguen igual.
        $this->withHeaders($headers)->withToken($token)
            ->postJson('/api/logout')
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Credentials', 'true');

        $this->assertSame(0, User::where('email', 'ana@kudos.test')->first()->tokens()->count());
    }
}
