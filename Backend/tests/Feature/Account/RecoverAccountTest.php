<?php

namespace Tests\Feature\Account;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Concerns\InteractsWithUsers;
use Tests\TestCase;

/**
 * Recuperar la cuenta con el código (POST /api/recover) y generar otro desde el perfil
 * (POST /api/profile/recovery-code). El cierre de sesiones está en SessionRevocationTest.
 */
class RecoverAccountTest extends TestCase
{
    use InteractsWithUsers, RefreshDatabase;

    private const WRONG_CODE = 'AAAA-BBBB-CCCC-DDDD-EEEE';

    private User $user;

    private string $code;

    protected function setUp(): void
    {
        parent::setUp();

        config(['kudos.auth.per_minute' => 100]);

        $this->user = User::factory()->create(['username' => 'ana_99']);
        $this->code = $this->user->issueRecoveryCode();
    }

    private function recover(string $code, string $username = 'ana_99', string $password = 'NuevaClave123!'): TestResponse
    {
        return $this->postJson('/api/recover', [
            'username' => $username,
            'recovery_code' => $code,
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }

    public function test_el_codigo_cambia_la_contrasena_y_devuelve_otro_que_tambien_vale(): void
    {
        $newCode = $this->recover($this->code, 'Ana_99')
            ->assertOk()
            ->assertJsonPath('message', 'Contraseña cambiada. Ya puedes iniciar sesión con ella.')
            ->json('data.recovery_code');

        $this->assertTrue(Hash::check('NuevaClave123!', $this->user->fresh()->password));

        // El usado ya no vale; el nuevo, sí.
        $this->recover($this->code, password: 'OtraClave123!')->assertStatus(422);
        $this->recover($newCode, password: 'OtraClave123!')->assertOk();
        $this->assertTrue(Hash::check('OtraClave123!', $this->user->fresh()->password));
    }

    public function test_el_error_no_distingue_la_cuenta_inexistente_la_que_no_tiene_codigo_y_el_codigo_incorrecto(): void
    {
        User::factory()->create(['username' => 'sin_codigo']);

        foreach (['ana_99', 'sin_codigo', 'no_existe'] as $username) {
            $this->recover(self::WRONG_CODE, $username)
                ->assertStatus(422)
                ->assertExactJson(['error' => [
                    'code' => 'validation_error',
                    'message' => 'El nombre de usuario o el código de recuperación no son correctos.',
                    'details' => ['recovery_code' => ['El nombre de usuario o el código de recuperación no son correctos.']],
                ]]);
        }

        $this->assertTrue(Hash::check('password', $this->user->fresh()->password));
    }

    public function test_a_la_sexta_en_una_hora_da_429_desde_cualquier_ip_y_aunque_la_cuenta_no_exista(): void
    {
        foreach (['ana_99', 'no_existe'] as $username) {
            // Una contraseña que no cumple los requisitos no gasta intentos.
            $this->recover($this->code, $username, 'corta')->assertJsonStructure(['error' => ['details' => ['password']]]);

            foreach (range(1, 5) as $attempt) {
                $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$attempt}"]);
                $this->recover(self::WRONG_CODE, $username)->assertStatus(422);
            }

            $this->recover($this->code, strtoupper($username))
                ->assertStatus(429)
                ->assertJsonPath('error.code', 'too_many_requests')
                ->assertJsonPath('error.message', 'Demasiados intentos de recuperar esta cuenta. Vuelve a intentarlo dentro de una hora.')
                ->assertHeader('Retry-After');
        }

        $this->travel(61)->minutes();
        $this->recover($this->code)->assertOk();
    }

    public function test_una_cuenta_suspendida_lo_sigue_estando_al_recuperarla(): void
    {
        $this->user->ban(true, null, 'Spam reiterado', $this->user->id);

        $this->recover($this->code)->assertOk();

        $this->postJson('/api/login', ['username' => 'ana_99', 'password' => 'NuevaClave123!'])->assertForbidden();
    }

    public function test_el_codigo_no_aparece_en_los_logs_si_la_recuperacion_falla(): void
    {
        $logged = '';
        Event::listen(function (MessageLogged $event) use (&$logged) {
            $logged .= $event->message.($event->context['exception'] ?? '');
        });
        User::saving(fn () => throw new RuntimeException('Fallo simulado al guardar.'));

        $this->recover($this->code)->assertStatus(500);

        // De la traza, solo los marcos de la aplicación: los del test llevan el código. PHP recorta los argumentos a
        // 15 caracteres.
        $this->assertStringContainsString('RecoverAccountAction->execute', $logged);
        $logged = Str::before($logged, 'RecoverAccountController->store');
        $this->assertStringNotContainsString(substr($this->code, 0, 9), $logged);
        $this->assertStringNotContainsString('NuevaClave123!', $logged);
    }

    public function test_generar_otro_codigo_pide_la_contrasena_y_anula_el_anterior(): void
    {
        $this->actingAs($this->user);

        $this->postJson('/api/profile/recovery-code', ['password' => 'incorrecta'])
            ->assertStatus(422)
            ->assertJsonPath('error.details.password.0', 'La contraseña no es correcta.');

        $newCode = $this->postJson('/api/profile/recovery-code', ['password' => 'password'])
            ->assertOk()
            ->json('data.recovery_code');

        $this->app['auth']->forgetGuards();
        $this->recover($this->code)->assertStatus(422);
        $this->recover($newCode)->assertOk();
    }

    public function test_la_sesion_dice_si_la_cuenta_tiene_codigo_pero_no_cual(): void
    {
        $response = $this->actingAs($this->user)->getJson('/api/profile/minimal')
            ->assertOk()
            ->assertJsonPath('data.has_recovery_code', true);
        $this->assertStringNotContainsString($this->user->recovery_code_hash, $response->getContent());

        $this->actingAs(User::factory()->create())->getJson('/api/profile/minimal')
            ->assertJsonPath('data.has_recovery_code', false);
    }
}
