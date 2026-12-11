<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Limitador `auth` (por IP, compartido) de POST /api/register, /api/login, /api/forgot-password y /api/reset-password.
 */
class AuthRateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_register_responde_429_con_el_formato_de_la_api_al_superar_el_limite_auth(): void
    {
        config(['kudos.auth.per_minute' => 2]);

        $this->postJson('/api/register', [])->assertStatus(422);
        $this->postJson('/api/register', [])->assertStatus(422);

        $this->postJson('/api/register', [])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'too_many_requests')
            ->assertJsonPath('error.message', 'Has hecho demasiados intentos. Espera un minuto y vuelve a intentarlo.')
            ->assertHeader('Retry-After');
    }

    public function test_forgot_password_responde_429_con_el_formato_de_la_api_al_superar_el_limite_auth(): void
    {
        config(['kudos.auth.per_minute' => 2]);

        $this->postJson('/api/forgot-password', ['email' => 'nadie@kudos.test'])->assertOk();
        $this->postJson('/api/forgot-password', ['email' => 'nadie@kudos.test'])->assertOk();

        $this->postJson('/api/forgot-password', ['email' => 'nadie@kudos.test'])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'too_many_requests')
            ->assertJsonPath('error.message', 'Has hecho demasiados intentos. Espera un minuto y vuelve a intentarlo.')
            ->assertHeader('Retry-After');
    }

    public function test_login_responde_429_al_superar_el_limite_auth_aunque_cambie_el_correo(): void
    {
        config(['kudos.auth.per_minute' => 2]);

        // Cada intento usa un correo distinto: el límite por correo e IP de LoginRequest no salta, el de la IP sí.
        $this->postJson('/api/login', ['email' => 'uno@kudos.test', 'password' => 'incorrecta'])->assertStatus(401);
        $this->postJson('/api/login', ['email' => 'dos@kudos.test', 'password' => 'incorrecta'])->assertStatus(401);

        $this->postJson('/api/login', ['email' => 'tres@kudos.test', 'password' => 'incorrecta'])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'too_many_requests')
            ->assertJsonPath('error.message', 'Has hecho demasiados intentos. Espera un minuto y vuelve a intentarlo.')
            ->assertHeader('Retry-After');
    }

    public function test_reset_password_responde_429_al_superar_el_limite_auth(): void
    {
        config(['kudos.auth.per_minute' => 2]);

        $payload = [
            'token' => 'token-falso',
            'email' => 'nadie@kudos.test',
            'password' => 'NuevaClave123!',
            'password_confirmation' => 'NuevaClave123!',
        ];

        $this->postJson('/api/reset-password', $payload)->assertStatus(422);
        $this->postJson('/api/reset-password', $payload)->assertStatus(422);

        $this->postJson('/api/reset-password', $payload)
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'too_many_requests')
            ->assertJsonPath('error.message', 'Has hecho demasiados intentos. Espera un minuto y vuelve a intentarlo.')
            ->assertHeader('Retry-After');
    }

    public function test_el_limite_auth_se_cuenta_por_ip(): void
    {
        config(['kudos.auth.per_minute' => 1]);

        $this->postJson('/api/forgot-password', ['email' => 'nadie@kudos.test'])->assertOk();
        $this->postJson('/api/forgot-password', ['email' => 'nadie@kudos.test'])->assertStatus(429);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->postJson('/api/forgot-password', ['email' => 'nadie@kudos.test'])
            ->assertOk();
    }
}
