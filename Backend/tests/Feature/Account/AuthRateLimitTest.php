<?php

namespace Tests\Feature\Account;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Limitador `auth` (por IP, compartido) de POST /api/register, /api/login y /api/recover, y límite diario de cuentas nuevas.
 */
class AuthRateLimitTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_recover_responde_429_al_superar_el_limite_auth(): void
    {
        config(['kudos.auth.per_minute' => 1]);

        $this->postJson('/api/recover', [])->assertStatus(422);
        $this->postJson('/api/recover', [])
            ->assertStatus(429)
            ->assertJsonPath('error.message', 'Has hecho demasiados intentos. Espera un minuto y vuelve a intentarlo.');
    }

    public function test_el_limite_auth_se_cuenta_por_ip(): void
    {
        config(['kudos.auth.per_minute' => 1]);

        $this->postJson('/api/register', [])->assertStatus(422);
        $this->postJson('/api/register', [])->assertStatus(429);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->postJson('/api/register', [])
            ->assertStatus(422);
    }

    public function test_las_cuentas_nuevas_se_limitan_por_ip_y_dia(): void
    {
        config(['kudos.auth.per_minute' => 100, 'kudos.auth.registrations_per_day' => 2]);

        $register = fn (string $username) => $this->postJson('/api/register', [
            'username' => $username,
            'password' => 'Secreta123!',
            'password_confirmation' => 'Secreta123!',
            'accept_privacy' => true,
            'age_confirmation' => true,
        ]);

        $register('cuenta_1')->assertCreated();
        // Un registro rechazado no gasta el cupo.
        $register('cuenta_1')->assertStatus(422);
        $register('cuenta_2')->assertCreated();

        $register('cuenta_3')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'too_many_requests')
            ->assertJsonPath('error.message', 'Se han creado demasiadas cuentas desde tu conexión. Vuelve a intentarlo mañana.')
            ->assertHeader('Retry-After');

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2']);
        $register('cuenta_3')->assertCreated();

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        $this->travel(25)->hours();
        $register('cuenta_4')->assertCreated();
    }
}
