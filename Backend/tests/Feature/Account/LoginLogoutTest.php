<?php

namespace Tests\Feature\Account;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Caracterización: login, logout y logout-all desde fuera del frontend (sin sesión). El login ya no emite
 * tokens; el logout todavía revoca el token Bearer con el que llegue (Sanctum los sigue aceptando).
 * Con la cookie de sesión: SessionLoginTest y SessionRevocationTest.
 */
class LoginLogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_correcto_devuelve_el_usuario_sin_token(): void
    {
        $user = User::factory()->create(['email' => 'ana@kudos.test']);

        $response = $this->postJson('/api/login', ['email' => 'ana@kudos.test', 'password' => 'password']);

        $response->assertOk()
            ->assertJsonPath('data.status', 'success')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.email', 'ana@kudos.test')
            ->assertJsonPath('data.user.role', 'user')
            ->assertJsonPath('data.user.is_admin', false)
            ->assertJsonMissingPath('data.access_token')
            ->assertJsonMissingPath('data.token_type');
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_login_por_nombre_de_usuario_o_por_correo(): void
    {
        $user = User::factory()->create(['username' => 'ana_99', 'email' => 'ana@kudos.test']);

        foreach (['ana_99', 'Ana_99', 'ana@kudos.test'] as $username) {
            $this->postJson('/api/login', ['username' => $username, 'password' => 'password'])
                ->assertOk()
                ->assertJsonPath('data.user.id', $user->id)
                ->assertJsonPath('data.user.name', 'ana_99')
                ->assertJsonPath('data.user.username', 'ana_99');
            $this->app['auth']->guard('web')->logout();
        }
    }

    public function test_login_de_una_cuenta_sin_correo(): void
    {
        User::factory()->create(['username' => 'ana_99', 'email' => null]);

        $this->postJson('/api/login', ['username' => 'ana_99', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.user.email', null);
    }

    public function test_el_error_no_dice_si_la_cuenta_existe_y_siempre_calcula_un_hash(): void
    {
        User::factory()->create(['username' => 'ana_99']);

        Hash::shouldReceive('check')->once()->andReturnFalse();
        $wrongPassword = $this->postJson('/api/login', ['username' => 'ana_99', 'password' => 'incorrecta'])->assertStatus(401);

        Hash::shouldReceive('make')->once()->andReturn('hash');
        $unknown = $this->postJson('/api/login', ['username' => 'nadie', 'password' => 'incorrecta'])->assertStatus(401);

        $this->assertSame($wrongPassword->json('error'), $unknown->json('error'));
    }

    public function test_los_intentos_se_limitan_por_usuario_escrito(): void
    {
        config(['kudos.auth.per_minute' => 100]);
        User::factory()->create(['username' => 'ana_99']);

        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/login', ['username' => 'ana_99', 'password' => 'incorrecta'])->assertStatus(401);
        }

        $this->postJson('/api/login', ['username' => 'ANA_99', 'password' => 'password'])->assertStatus(429);
        $this->postJson('/api/login', ['username' => 'otra', 'password' => 'incorrecta'])->assertStatus(401);
    }

    public function test_login_lee_el_usuario_una_sola_vez(): void
    {
        User::factory()->create(['email' => 'ana@kudos.test']);

        $userQueries = 0;
        DB::listen(function ($query) use (&$userQueries) {
            if (preg_match('/^select .* from "users"/i', $query->sql)) {
                $userQueries++;
            }
        });

        $this->postJson('/api/login', ['email' => 'ana@kudos.test', 'password' => 'password'])->assertOk();

        $this->assertSame(1, $userQueries);
    }

    public function test_login_de_un_admin_devuelve_el_rol_admin(): void
    {
        $this->seedRolesAndPermissions();
        $admin = User::factory()->create(['email' => 'admin@kudos.test']);
        $admin->assignRole('admin');

        $this->postJson('/api/login', ['email' => 'admin@kudos.test', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.user.role', 'admin')
            ->assertJsonPath('data.user.is_admin', true);
    }

    public function test_el_login_y_la_cabecera_comparten_los_campos_de_la_sesion(): void
    {
        $user = User::factory()->create(['email' => 'ana@kudos.test']);

        $login = $this->postJson('/api/login', ['email' => 'ana@kudos.test', 'password' => 'password'])->assertOk();

        $this->assertEqualsCanonicalizing([
            'id', 'name', 'username', 'email', 'email_verified_at', 'total_kudos', 'creations_accepted',
            'login_streak_count', 'last_login_streak_date', 'role', 'is_admin', 'has_recovery_code', 'interests',
        ], array_keys($login->json('data.user')));

        $minimal = $this->actingAs($user)->getJson('/api/profile/minimal')->assertOk();

        $this->assertEqualsCanonicalizing([
            'id', 'name', 'username', 'avatar', 'total_kudos', 'ranking_position', 'email_verified_at', 'role', 'is_admin',
            'has_recovery_code',
        ], array_keys($minimal->json('data')));

        foreach (['id', 'name', 'username', 'email_verified_at', 'total_kudos', 'role', 'is_admin', 'has_recovery_code'] as $field) {
            $this->assertSame($login->json("data.user.{$field}"), $minimal->json("data.{$field}"), $field);
        }
    }

    public function test_login_con_credenciales_incorrectas_da_401_sin_token(): void
    {
        User::factory()->create(['email' => 'ana@kudos.test']);

        // La ficha decía 422; el código responde 401 (AuthenticatedSessionController:29-35).
        $this->postJson('/api/login', ['email' => 'ana@kudos.test', 'password' => 'incorrecta'])
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'unauthenticated');

        $this->postJson('/api/login', ['email' => 'nadie@kudos.test', 'password' => 'password'])
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'unauthenticated');

        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_login_sin_campos_da_422(): void
    {
        $this->postJson('/api/login', [])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonStructure(['error' => ['details' => ['username', 'password']]]);
    }

    public function test_login_de_una_cuenta_baneada_da_403_sin_token(): void
    {
        User::factory()->create([
            'email' => 'ana@kudos.test',
            'is_banned' => true,
            'banned_until' => null,
            'ban_reason' => 'Spam reiterado',
        ]);

        $this->postJson('/api/login', ['email' => 'ana@kudos.test', 'password' => 'password'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'forbidden')
            ->assertJsonPath('error.details.ban_reason', 'Spam reiterado')
            ->assertJsonPath('error.details.banned_until', null);

        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_login_con_un_baneo_temporal_vigente_da_403_con_la_fecha(): void
    {
        User::factory()->create([
            'email' => 'ana@kudos.test',
            'is_banned' => true,
            'banned_until' => now()->addDays(3),
            'ban_reason' => 'Insultos',
        ]);

        $response = $this->postJson('/api/login', ['email' => 'ana@kudos.test', 'password' => 'password'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'forbidden');

        $this->assertNotNull($response->json('error.details.banned_until'));
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_login_con_un_baneo_caducado_entra(): void
    {
        User::factory()->create([
            'email' => 'ana@kudos.test',
            'is_banned' => true,
            'banned_until' => now()->subDay(),
            'ban_reason' => 'Insultos',
        ]);

        $this->postJson('/api/login', ['email' => 'ana@kudos.test', 'password' => 'password'])
            ->assertOk();
    }

    public function test_una_peticion_autenticada_no_escribe_last_used_at(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('web')->plainTextToken;

        $this->withToken($token)->getJson('/api/profile')->assertOk();

        $this->assertNull($user->tokens()->value('last_used_at'));
    }

    public function test_logout_revoca_solo_el_token_actual(): void
    {
        $user = User::factory()->create();
        $current = $user->createToken('movil')->plainTextToken;
        $other = $user->createToken('web')->plainTextToken;

        $this->withToken($current)->postJson('/api/logout')
            ->assertOk()
            ->assertJsonStructure(['message']);

        $this->assertSame(1, $user->tokens()->count());
        $this->assertSame('web', $user->tokens()->value('name'));

        $this->app['auth']->forgetGuards();
        $this->withToken($current)->getJson('/api/profile')->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->withToken($other)->getJson('/api/profile')->assertOk();
    }

    public function test_logout_all_revoca_todos_los_tokens(): void
    {
        $user = User::factory()->create();
        $first = $user->createToken('movil')->plainTextToken;
        $second = $user->createToken('web')->plainTextToken;

        $this->withToken($first)->postJson('/api/logout-all')->assertOk();

        $this->assertSame(0, $user->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->withToken($second)->getJson('/api/profile')->assertUnauthorized();
    }

    public function test_logout_y_logout_all_sin_sesion_dan_401(): void
    {
        $this->postJson('/api/logout')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');

        $this->postJson('/api/logout-all')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');
    }
}
