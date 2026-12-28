<?php

namespace Tests\Feature\Account;

use App\Actions\Account\UpdateProfileAction;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Datos y ajustes del perfil propio: PUT /api/profile.
 */
class ProfileUpdateTest extends TestCase
{
    use CreatesItems, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createCategory();
        $this->createCategory('series', 'Series');
    }

    public function test_un_perfil_nuevo_es_privado_sin_intereses_y_con_el_nombre_de_usuario_del_registro(): void
    {
        // Se registra antes de autenticar a nadie.
        $this->postJson('/api/register', [
            'username' => 'usuario_nuevo',
            'password' => 'Secreta123!',
            'password_confirmation' => 'Secreta123!',
            'accept_privacy' => true,
            'age_confirmation' => true,
        ])->assertCreated();

        $registered = User::query()->where('username', 'usuario_nuevo')->firstOrFail();
        $this->actingAs($registered, 'sanctum');

        $this->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('data.is_public', false)
            ->assertJsonPath('data.interests', [])
            ->assertJsonPath('data.username', 'usuario_nuevo');
        $this->assertDatabaseHas('profiles', ['user_id' => $registered->id, 'is_public' => false]);
    }

    public function test_put_profile_guarda_username_e_is_public(): void
    {
        $user = $this->actingAsUser();

        $this->putJson('/api/profile', ['username' => 'ana_99', 'is_public' => true, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.username', 'ana_99')
            ->assertJsonPath('data.is_public', true);

        $this->assertSame('ana_99', $user->fresh()->username);
        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'is_public' => true]);
    }

    public function test_el_username_se_guarda_en_minusculas_y_sin_espacios(): void
    {
        $user = $this->actingAsUser();

        $this->putJson('/api/profile', ['username' => '  Ana_99 ', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.username', 'ana_99');

        $this->assertSame('ana_99', $user->fresh()->username);
    }

    public function test_un_username_invalido_o_reservado_da_422(): void
    {
        $this->actingAsUser();

        foreach (['ab', str_repeat('a', 31), 'ana-99', 'añ0_x', 'ana 99', 'admin', 'ADMIN', 'buscar', 'ranking'] as $invalid) {
            $this->putJson('/api/profile', ['username' => $invalid])
                ->assertStatus(422)
                ->assertJsonPath('error.code', 'validation_error')
                ->assertJsonStructure(['error' => ['details' => ['username']]]);
        }
    }

    public function test_un_username_repetido_da_422_y_el_propio_se_acepta(): void
    {
        User::factory()->create(['username' => 'ana_99']);
        $this->actingAsUser(['username' => 'propio_1']);

        $this->putJson('/api/profile', ['username' => 'ana_99'])
            ->assertStatus(422)
            ->assertJsonPath('error.details.username.0', 'Ese nombre de usuario ya está en uso.');

        $this->putJson('/api/profile', ['username' => 'propio_1'])
            ->assertOk()
            ->assertJsonPath('data.username', 'propio_1');
    }

    public function test_el_username_no_se_puede_vaciar(): void
    {
        $user = $this->actingAsUser(['username' => 'ana_99']);

        foreach ([null, '', '  '] as $empty) {
            $this->putJson('/api/profile', ['username' => $empty])
                ->assertStatus(422)
                ->assertJsonPath('error.details.username.0', 'El nombre de usuario es obligatorio.');
        }

        $this->assertSame('ana_99', $user->fresh()->username);
    }

    public function test_sin_username_ni_is_public_no_se_tocan(): void
    {
        $user = $this->actingAsUser(['username' => 'ana_99']);
        $user->profile->update(['is_public' => true]);

        $this->putJson('/api/profile', ['biography' => 'Hola'])
            ->assertOk()
            ->assertJsonPath('data.username', 'ana_99')
            ->assertJsonPath('data.is_public', true);

        $this->assertSame('ana_99', $user->fresh()->username);
        $this->assertTrue((bool) $user->profile->fresh()->is_public);
    }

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

    public function test_guardar_el_formulario_sin_cambiar_el_correo_ni_el_username_no_pide_la_contrasena(): void
    {
        $user = $this->actingAsUser(['email' => 'ana@kudos.test']);

        $this->putJson('/api/profile', ['username' => $user->username, 'email' => 'ana@kudos.test', 'biography' => 'Hola'])
            ->assertOk()
            ->assertJsonPath('data.biography', 'Hola');
    }

    public function test_el_perfil_rechaza_una_fecha_de_nacimiento_de_13_anos(): void
    {
        $this->actingAsUser();

        $this->putJson('/api/profile', ['birthdate' => now()->subYears(13)->subMonths(6)->toDateString()])
            ->assertStatus(422)
            ->assertJsonPath('error.details.birthdate.0', 'Debes tener al menos 14 años para registrarte.');
    }

    public function test_el_perfil_acepta_una_fecha_de_nacimiento_de_14_anos(): void
    {
        $this->actingAsUser();

        $this->putJson('/api/profile', ['birthdate' => now()->subYears(14)->subMonth()->toDateString()])
            ->assertOk();
    }

    public function test_los_intereses_se_guardan_y_se_vacian(): void
    {
        $user = $this->actingAsUser();

        foreach ([['peliculas', 'series'], []] as $interests) {
            $this->putJson('/api/profile', ['interests' => $interests])
                ->assertOk()
                ->assertJsonPath('data.interests', $interests);

            $this->assertSame($interests, $user->profile->fresh()->interests);
        }
    }

    public function test_los_intereses_inexistentes_inactivos_o_repetidos_dan_422(): void
    {
        $user = $this->actingAsUser();
        $user->profile->update(['interests' => ['peliculas']]);
        $this->createCategory('juegos', 'Juegos', ['is_active' => false]);

        $this->putJson('/api/profile', ['interests' => ['peliculas', 'no-existe']])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonStructure(['error' => ['details' => ['interests.1']]]);

        $this->putJson('/api/profile', ['interests' => ['juegos']])
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['interests.0']]]);

        $this->putJson('/api/profile', ['interests' => ['series', 'series']])
            ->assertStatus(422);

        $this->assertSame(['peliculas'], $user->profile->fresh()->interests);
    }

    public function test_las_plataformas_se_guardan_y_se_vacian(): void
    {
        $user = $this->actingAsUser();

        foreach ([[8, 541], []] as $ids) {
            $this->putJson('/api/profile', ['watch_provider_ids' => $ids])
                ->assertOk()
                ->assertJsonPath('data.watch_provider_ids', $ids);

            $this->assertSame($ids, $user->profile->fresh()->watch_provider_ids);
        }
    }

    #[TestWith([['Netflix']])]
    #[TestWith([['8']])]
    #[TestWith([[0]])]
    #[TestWith([[8, 8]])]
    public function test_unas_plataformas_no_validas_dan_422(array $ids): void
    {
        $user = $this->actingAsUser();
        $user->profile->update(['watch_provider_ids' => [541]]);

        $response = $this->putJson('/api/profile', ['watch_provider_ids' => $ids])->assertUnprocessable();

        $this->assertSame(['La selección de plataformas no es válida.'], $response->json('error.details')['watch_provider_ids.0'] ?? null);
        $this->assertSame([541], $user->profile->fresh()->watch_provider_ids);
    }

    public function test_sin_interests_no_los_toca(): void
    {
        $user = $this->actingAsUser();
        $user->profile->update(['interests' => ['series'], 'city' => 'Madrid', 'biography' => 'Hola']);

        $this->putJson('/api/profile', ['city' => 'Valencia'])->assertOk();

        $profile = $user->profile->fresh();
        $this->assertSame(['series'], $profile->interests);
        $this->assertSame('Valencia', $profile->city);

        // Al revés: guardar intereses no cambia el resto
        $this->putJson('/api/profile', ['interests' => ['peliculas']])->assertOk();

        $profile = $user->profile->fresh();
        $this->assertSame(['peliculas'], $profile->interests);
        $this->assertSame('Valencia', $profile->city);
        $this->assertSame('Hola', $profile->biography);
    }

    /** Cada ajuste sale además en la exportación de los datos. */
    #[TestWith(['show_dna'])]
    #[TestWith(['wishlist_matches_enabled'])]
    #[TestWith(['ratings_visible_to_connections'])]
    #[TestWith(['soulmates_enabled'])]
    #[TestWith(['push_offer_dismissed'])]
    #[TestWith(['getting_started_dismissed'])]
    #[TestWith(['social_settings_decided'])]
    public function test_los_ajustes_vienen_apagados_y_se_guardan(string $setting): void
    {
        $user = $this->actingAsUser();
        $this->getJson('/api/profile')->assertOk()->assertJsonPath("data.{$setting}", false);

        $this->putJson('/api/profile', [$setting => true])->assertOk()->assertJsonPath("data.{$setting}", true);

        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, $setting => true]);
        $this->getJson('/api/profile/export')->assertOk()->assertJsonPath("data.profile.{$setting}", true);
    }

    public function test_tocar_un_ajuste_social_cuenta_como_haber_decidido_aunque_sea_para_apagarlo(): void
    {
        $user = $this->actingAsUser();

        $this->putJson('/api/profile', ['city' => 'Lugo'])->assertOk()->assertJsonPath('data.social_settings_decided', false);

        foreach (Profile::SOCIAL_SETTINGS as $setting) {
            $user->profile->update(['social_settings_decided' => false]);

            $this->putJson('/api/profile', [$setting => false])->assertOk()->assertJsonPath('data.social_settings_decided', true);
        }
    }

    public function test_la_migracion_da_por_decidido_a_quien_ya_compartia_algo(): void
    {
        [$ana, $berto] = User::factory()->count(2)->create();
        $ana->profile->update(['show_dna' => true]);
        $migration = require database_path('migrations/2026_12_28_000001_add_getting_started_to_profiles_table.php');

        $migration->down();
        $migration->up();

        $this->assertTrue($ana->profile->fresh()->social_settings_decided);
        $this->assertFalse($berto->profile->fresh()->social_settings_decided);
        $this->assertFalse($ana->profile->fresh()->getting_started_dismissed);
    }
}
