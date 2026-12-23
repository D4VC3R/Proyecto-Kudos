<?php

namespace Tests\Feature\Account;

use App\Actions\Account\UpdateProfileAction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithUsers;
use Tests\TestCase;

/**
 * Correo opcional del perfil y contraseña al cambiar los datos con los que se inicia sesión: PUT /api/profile.
 */
class ProfileEmailTest extends TestCase
{
    use InteractsWithUsers, RefreshDatabase;

    public function test_el_correo_se_anade_se_cambia_y_se_borra(): void
    {
        $user = $this->actingAsUser(['email' => null]);

        foreach (['Ana@Kudos.test' => 'ana@kudos.test', 'otra@kudos.test' => 'otra@kudos.test', '' => null] as $sent => $stored) {
            $this->putJson('/api/profile', ['email' => $sent, 'password' => 'password'])
                ->assertOk()
                ->assertJsonPath('data.email', $stored);

            $this->assertSame($stored, $user->fresh()->email);
        }
    }

    public function test_con_el_correo_del_perfil_se_inicia_sesion_sin_distinguir_mayusculas(): void
    {
        $user = User::factory()->create(['email' => 'ana@kudos.test']);

        $this->postJson('/api/login', ['username' => 'Ana@Kudos.test', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id);
    }

    public function test_un_correo_invalido_o_de_otra_cuenta_da_422(): void
    {
        User::factory()->create(['email' => 'ana@kudos.test']);
        $user = $this->actingAsUser(['email' => null]);

        foreach (['sin-arroba' => 'El correo electrónico no es válido.', 'ANA@kudos.test' => 'Ese correo ya está en uso.'] as $email => $message) {
            $this->putJson('/api/profile', ['email' => $email, 'password' => 'password'])
                ->assertStatus(422)
                ->assertJsonPath('error.details.email.0', $message);
        }

        $this->assertNull($user->fresh()->email);
    }

    public function test_si_otra_peticion_se_queda_antes_con_el_correo_el_error_es_del_correo(): void
    {
        User::factory()->create(['email' => 'ana@kudos.test']);
        $user = User::factory()->create(['email' => null]);

        try {
            app(UpdateProfileAction::class)->execute($user, ['email' => 'ana@kudos.test']);
            $this->fail('El correo repetido se ha guardado.');
        } catch (ValidationException $e) {
            $this->assertSame(['email' => ['Ese correo ya está en uso.']], $e->errors());
        }
    }

    public function test_cambiar_el_correo_o_el_nombre_de_usuario_exige_la_contrasena_actual(): void
    {
        $user = $this->actingAsUser(['email' => 'ana@kudos.test']);
        $username = $user->username;

        foreach ([['email' => 'otra@kudos.test'], ['email' => null], ['username' => 'otro_nombre']] as $change) {
            $this->putJson('/api/profile', $change)
                ->assertStatus(422)
                ->assertJsonPath('error.details.password.0', 'Escribe tu contraseña para cambiar el nombre de usuario o el correo.');

            $this->putJson('/api/profile', [...$change, 'password' => 'incorrecta'])
                ->assertStatus(422)
                ->assertJsonPath('error.details.password.0', 'La contraseña no es correcta.');
        }

        $this->assertSame('ana@kudos.test', $user->fresh()->email);
        $this->assertSame($username, $user->fresh()->username);
    }

    public function test_guardar_el_formulario_sin_cambiarlos_no_pide_la_contrasena(): void
    {
        $user = $this->actingAsUser(['email' => 'ana@kudos.test']);

        $this->putJson('/api/profile', ['username' => $user->username, 'email' => 'ana@kudos.test', 'biography' => 'Hola'])
            ->assertOk()
            ->assertJsonPath('data.biography', 'Hola');
    }
}
