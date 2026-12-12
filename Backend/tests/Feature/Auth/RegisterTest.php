<?php

namespace Tests\Feature\Auth;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

/**
 * Registro de usuarios: casilla de privacidad y declaración de 14 años obligatorias.
 */
class RegisterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // El evento Registered nunca debe enviar nada real.
        Notification::fake();
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Usuario Nuevo',
            'email' => 'nuevo@kudos.test',
            'password' => 'Secreta123!',
            'password_confirmation' => 'Secreta123!',
            'accept_privacy' => true,
            'age_confirmation' => true,
        ], $overrides);
    }

    public function test_registro_con_las_casillas_crea_el_usuario_y_guarda_privacy_accepted_at(): void
    {
        $this->freezeTime();

        $this->postJson('/api/register', $this->validPayload())
            ->assertCreated()
            ->assertJsonStructure([
                'message',
                'data' => ['user' => ['id', 'name', 'email'], 'requires_email_verification'],
            ]);

        $user = User::query()->where('email', 'nuevo@kudos.test')->first();

        $this->assertNotNull($user);
        $this->assertNotNull($user->privacy_accepted_at);
        $this->assertSame(now()->toDateTimeString(), $user->privacy_accepted_at->toDateTimeString());
    }

    public function test_la_respuesta_del_registro_mantiene_exactamente_sus_campos(): void
    {
        config(['auth.verification.enabled' => true]);

        $response = $this->postJson('/api/register', $this->validPayload())->assertCreated();

        $user = User::query()->where('email', 'nuevo@kudos.test')->firstOrFail();

        $response->assertExactJson([
            'message' => 'Usuario creado correctamente.',
            'data' => [
                'user' => ['id' => $user->id, 'name' => 'Usuario Nuevo', 'email' => 'nuevo@kudos.test'],
                'requires_email_verification' => true,
            ],
        ]);
    }

    public function test_registro_asigna_el_rol_user_crea_el_perfil_y_lanza_registered_una_vez(): void
    {
        Event::fake([Registered::class]);

        $this->postJson('/api/register', $this->validPayload())->assertCreated();

        $user = User::query()->where('email', 'nuevo@kudos.test')->firstOrFail();

        $this->assertTrue($user->hasRole('user'));
        $this->assertNotNull($user->profile);
        $this->assertTrue(Hash::check('Secreta123!', $user->password));
        Event::assertDispatchedTimes(Registered::class, 1);
        Event::assertDispatched(Registered::class, fn (Registered $event) => $event->user->is($user));
    }

    public function test_con_la_verificacion_apagada_la_cuenta_nace_verificada(): void
    {
        config(['auth.verification.enabled' => false]);

        $this->postJson('/api/register', $this->validPayload())
            ->assertCreated()
            ->assertJsonPath('data.requires_email_verification', false);

        $this->assertNotNull(User::query()->where('email', 'nuevo@kudos.test')->value('email_verified_at'));
    }

    public function test_con_la_verificacion_encendida_la_cuenta_queda_sin_verificar(): void
    {
        config(['auth.verification.enabled' => true]);

        $this->postJson('/api/register', $this->validPayload())
            ->assertCreated()
            ->assertJsonPath('data.requires_email_verification', true);

        $this->assertNull(User::query()->where('email', 'nuevo@kudos.test')->value('email_verified_at'));
    }

    public function test_si_falla_el_perfil_no_queda_el_usuario(): void
    {
        // Un fallo al crear el perfil deshace la transacción entera.
        Profile::creating(fn () => throw new RuntimeException('Fallo simulado al crear el perfil.'));

        $this->withoutExceptionHandling();

        try {
            $this->postJson('/api/register', $this->validPayload());
            $this->fail('El registro tenía que fallar.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Fallo simulado al crear el perfil.', $exception->getMessage());
        }

        $this->assertDatabaseMissing('users', ['email' => 'nuevo@kudos.test']);
    }

    public function test_registro_sin_aceptar_la_privacidad_da_422(): void
    {
        $payload = $this->validPayload();
        unset($payload['accept_privacy']);

        $this->postJson('/api/register', $payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonStructure(['error' => ['details' => ['accept_privacy']]])
            ->assertJsonPath('error.details.accept_privacy.0', 'Debes aceptar la política de privacidad.');

        $this->assertDatabaseMissing('users', ['email' => 'nuevo@kudos.test']);
    }

    public function test_registro_sin_confirmar_la_edad_da_422(): void
    {
        $payload = $this->validPayload();
        unset($payload['age_confirmation']);

        $this->postJson('/api/register', $payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonStructure(['error' => ['details' => ['age_confirmation']]])
            ->assertJsonPath('error.details.age_confirmation.0', 'Debes confirmar que tienes 14 años o más.');

        $this->assertDatabaseMissing('users', ['email' => 'nuevo@kudos.test']);
    }

    public function test_registro_con_las_casillas_desmarcadas_da_422(): void
    {
        $payload = $this->validPayload(['accept_privacy' => false, 'age_confirmation' => false]);

        $this->postJson('/api/register', $payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonStructure(['error' => ['details' => ['accept_privacy', 'age_confirmation']]]);

        $this->assertDatabaseMissing('users', ['email' => 'nuevo@kudos.test']);
    }
}
