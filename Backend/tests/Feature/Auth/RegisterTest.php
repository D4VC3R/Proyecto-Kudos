<?php

namespace Tests\Feature\Auth;

use App\Models\Profile;
use App\Models\User;
use App\Support\RecoveryCode;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\TestWith;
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
            'username' => 'usuario_nuevo',
            'password' => 'Secreta123!',
            'password_confirmation' => 'Secreta123!',
            'accept_privacy' => true,
            'age_confirmation' => true,
        ], $overrides);
    }

    public function test_registro_con_las_casillas_crea_el_usuario_y_guarda_privacy_accepted_at(): void
    {
        $this->freezeTime();

        $this->postJson('/api/register', $this->validPayload())->assertCreated();

        $user = User::query()->where('username', 'usuario_nuevo')->first();

        $this->assertNotNull($user);
        $this->assertNotNull($user->privacy_accepted_at);
        $this->assertSame(now()->toDateTimeString(), $user->privacy_accepted_at->toDateTimeString());
    }

    public function test_la_respuesta_del_registro_mantiene_exactamente_sus_campos(): void
    {
        $response = $this->postJson('/api/register', $this->validPayload())->assertCreated();

        $user = User::query()->where('username', 'usuario_nuevo')->firstOrFail();

        // Del código solo se guarda el hash.
        $code = $response->json('data.recovery_code');
        $this->assertSame(RecoveryCode::hash($code), $user->recovery_code_hash);

        $response->assertExactJson([
            'message' => 'Usuario creado correctamente.',
            'data' => [
                'user' => ['id' => $user->id, 'name' => 'usuario_nuevo', 'username' => 'usuario_nuevo'],
                'requires_email_verification' => false,
                'recovery_code' => $code,
            ],
        ]);
    }

    public function test_el_nombre_y_el_correo_enviados_no_se_leen(): void
    {
        $this->postJson('/api/register', $this->validPayload(['name' => 'Ana Pérez', 'email' => 'no-es-un-correo']))->assertCreated();

        $this->assertDatabaseHas('users', ['username' => 'usuario_nuevo', 'name' => 'usuario_nuevo', 'email' => null]);
    }

    public function test_el_nombre_de_usuario_se_guarda_en_minusculas(): void
    {
        $this->postJson('/api/register', $this->validPayload(['username' => ' Usuario_NUEVO ']))
            ->assertCreated()
            ->assertJsonPath('data.user.username', 'usuario_nuevo');
    }

    public function test_un_nombre_de_usuario_repetido_da_422_tambien_con_mayusculas(): void
    {
        User::factory()->create(['username' => 'usuario_nuevo']);

        foreach (['usuario_nuevo', 'Usuario_Nuevo'] as $username) {
            $this->postJson('/api/register', $this->validPayload(['username' => $username]))
                ->assertStatus(422)
                ->assertJsonPath('error.details.username.0', 'Ese nombre de usuario ya está en uso.');
        }
    }

    public function test_si_otra_alta_se_queda_antes_con_el_nombre_da_422(): void
    {
        // El nombre se ocupa entre la validación y el guardado: lo detecta el índice único.
        User::creating(function () {
            User::withoutEvents(fn () => User::factory()->create(['username' => 'usuario_nuevo']));
        });

        $this->postJson('/api/register', $this->validPayload())
            ->assertStatus(422)
            ->assertJsonPath('error.details.username.0', 'Ese nombre de usuario ya está en uso.');
    }

    #[TestWith([null], 'sin nombre')]
    #[TestWith(['ab'], 'corto')]
    #[TestWith(['aaaaaaaaaabbbbbbbbbbccccccccccd'], 'largo')]
    #[TestWith(['ana-99'], 'con guion')]
    #[TestWith(['ana@kudos.test'], 'correo')]
    #[TestWith(['añil'], 'con eñe')]
    #[TestWith(['admin'], 'reservado')]
    #[TestWith(['ADMIN'], 'reservado en mayúsculas')]
    #[TestWith([['ana']], 'lista')]
    public function test_un_nombre_de_usuario_no_admitido_da_422(mixed $username): void
    {
        $this->postJson('/api/register', $this->validPayload(['username' => $username]))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonStructure(['error' => ['details' => ['username']]]);

        $this->assertSame(0, User::query()->count());
    }

    public function test_registro_asigna_el_rol_user_crea_el_perfil_y_lanza_registered_una_vez(): void
    {
        Event::fake([Registered::class]);

        $this->postJson('/api/register', $this->validPayload())->assertCreated();

        $user = User::query()->where('username', 'usuario_nuevo')->firstOrFail();

        $this->assertTrue($user->hasRole('user'));
        $this->assertNotNull($user->profile);
        $this->assertTrue(Hash::check('Secreta123!', $user->password));
        Event::assertDispatchedTimes(Registered::class, 1);
        Event::assertDispatched(Registered::class, fn (Registered $event) => $event->user->is($user));
    }

    public function test_la_cuenta_nace_verificada_aunque_la_verificacion_este_encendida(): void
    {
        config(['auth.verification.enabled' => true]);

        $this->postJson('/api/register', $this->validPayload())->assertCreated();

        $this->assertNotNull(User::query()->where('username', 'usuario_nuevo')->value('email_verified_at'));
        Notification::assertNothingSent();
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

        $this->assertDatabaseMissing('users', ['username' => 'usuario_nuevo']);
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

        $this->assertDatabaseMissing('users', ['username' => 'usuario_nuevo']);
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

        $this->assertDatabaseMissing('users', ['username' => 'usuario_nuevo']);
    }

    public function test_registro_con_las_casillas_desmarcadas_da_422(): void
    {
        $payload = $this->validPayload(['accept_privacy' => false, 'age_confirmation' => false]);

        $this->postJson('/api/register', $payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonStructure(['error' => ['details' => ['accept_privacy', 'age_confirmation']]]);

        $this->assertDatabaseMissing('users', ['username' => 'usuario_nuevo']);
    }
}
