<?php

namespace Tests\Feature\Account;

use App\Models\Profile;
use App\Models\User;
use App\Support\RecoveryCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\Concerns\BrowsesAsFrontend;
use Tests\TestCase;

/**
 * Registro de usuarios: casilla de privacidad y declaración de 14 años obligatorias, y sesión abierta al terminar.
 */
class RegisterTest extends TestCase
{
    use BrowsesAsFrontend, RefreshDatabase;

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
                'user' => [
                    'id' => $user->id,
                    'name' => 'usuario_nuevo',
                    'username' => 'usuario_nuevo',
                    'total_kudos' => 0,
                    'role' => 'user',
                    'is_admin' => false,
                    'has_recovery_code' => true,
                    'email' => null,
                    'creations_accepted' => 0,
                    'login_streak_count' => 0,
                    'last_login_streak_date' => null,
                    'interests' => [],
                ],
                'recovery_code' => $code,
            ],
        ]);
    }

    public function test_el_registro_abre_la_sesion_con_otro_id_y_sin_recordarme(): void
    {
        $this->setUpFrontendSession();
        $jar = [];
        $this->browse('GET', '/sanctum/csrf-cookie', $jar)->assertNoContent();
        $anonymous = $jar[config('session.cookie')];

        $id = $this->browse('POST', '/api/register', $jar, $this->validPayload())->assertCreated()->json('data.user.id');

        $this->assertNotSame($anonymous, $jar[config('session.cookie')]);
        $this->assertFalse(DB::table('sessions')->where('id', $anonymous)->exists());
        $this->assertArrayNotHasKey($this->recallerName(), $jar);
        $this->browse('GET', '/api/profile/minimal', $jar)->assertOk()->assertJsonPath('data.id', $id);
    }

    public function test_un_registro_que_falla_no_abre_sesion(): void
    {
        $this->setUpFrontendSession();
        config(['kudos.auth.per_minute' => 1]);
        $jar = [];

        $this->browse('POST', '/api/register', $jar, $this->validPayload(['accept_privacy' => false]))->assertStatus(422);
        $this->browse('GET', '/api/profile/minimal', $jar)->assertUnauthorized();

        $this->browse('POST', '/api/register', $jar, $this->validPayload())->assertStatus(429);
        $this->browse('GET', '/api/profile/minimal', $jar)->assertUnauthorized();
    }

    public function test_el_correo_enviado_no_se_lee(): void
    {
        $this->postJson('/api/register', $this->validPayload(['email' => 'no-es-un-correo']))->assertCreated();

        $this->assertDatabaseHas('users', ['username' => 'usuario_nuevo', 'email' => null]);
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

    public function test_registro_asigna_el_rol_user_y_crea_el_perfil(): void
    {
        $this->postJson('/api/register', $this->validPayload())->assertCreated();

        $user = User::query()->where('username', 'usuario_nuevo')->firstOrFail();

        $this->assertTrue($user->hasRole('user'));
        $this->assertNotNull($user->profile);
        $this->assertTrue(Hash::check('Secreta123!', $user->password));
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

    #[TestWith(['accept_privacy', null, 'Debes aceptar la política de privacidad.'], 'sin la privacidad')]
    #[TestWith(['accept_privacy', false, 'Debes aceptar la política de privacidad.'], 'privacidad desmarcada')]
    #[TestWith(['age_confirmation', null, 'Debes confirmar que tienes 14 años o más.'], 'sin la edad')]
    #[TestWith(['age_confirmation', false, 'Debes confirmar que tienes 14 años o más.'], 'edad desmarcada')]
    public function test_registro_sin_marcar_una_casilla_da_422(string $field, ?bool $value, string $message): void
    {
        $payload = array_filter($this->validPayload([$field => $value]), fn ($sent) => $sent !== null);

        $this->postJson('/api/register', $payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonPath('error.details', [$field => [$message]]);

        $this->assertDatabaseMissing('users', ['username' => 'usuario_nuevo']);
    }
}
