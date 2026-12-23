<?php

namespace Tests\Feature\Account;

use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BrowsesAsFrontend;
use Tests\Concerns\CreatesItems;
use Tests\Concerns\InteractsWithUsers;
use Tests\TestCase;

/**
 * Login y logout del frontend con la cookie de sesión de Sanctum, sin enviar el Bearer.
 */
class SessionLoginTest extends TestCase
{
    use BrowsesAsFrontend, CreatesItems, InteractsWithUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFrontendSession();
    }

    public function test_el_login_abre_una_sesion_que_autentica_sin_el_bearer(): void
    {
        $user = User::factory()->create(['email' => 'ana@kudos.test']);

        $jar = $this->loginFromFrontend('ana@kudos.test');

        $this->assertArrayHasKey(config('session.cookie'), $jar);
        $this->assertSame(1, $this->sessionRowsOf($user->id));
        $this->browse('GET', '/api/profile/minimal', $jar)
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    /** Si cambia el nombre se cierran todas las sesiones, y /privacidad lo cita. */
    public function test_la_cookie_de_sesion_se_llama_kudos_session(): void
    {
        $this->assertSame('kudos-session', config('session.cookie'));
    }

    public function test_el_login_cambia_el_id_de_la_sesion(): void
    {
        User::factory()->create(['email' => 'ana@kudos.test']);

        // La SPA ya tiene una sesión anónima (la abre /sanctum/csrf-cookie al cargar).
        $jar = [];
        $this->browse('GET', '/sanctum/csrf-cookie', $jar)->assertNoContent();
        $anonymous = $jar[config('session.cookie')];

        $this->browse('POST', '/api/login', $jar, ['email' => 'ana@kudos.test', 'password' => 'password'])->assertOk();

        $this->assertNotSame($anonymous, $jar[config('session.cookie')]);
        $this->assertFalse(DB::table('sessions')->where('id', $anonymous)->exists());
    }

    public function test_sin_recordarme_no_hay_cookie_de_larga_duracion(): void
    {
        $user = User::factory()->create(['email' => 'ana@kudos.test']);

        $jar = $this->loginFromFrontend('ana@kudos.test');

        $this->assertArrayNotHasKey($this->recallerName(), $jar);
        $this->assertSame($user->remember_token, $user->fresh()->remember_token);
    }

    public function test_recordarme_dura_30_dias_y_abre_sesion_cuando_la_sesion_ya_no_existe(): void
    {
        $this->freezeTime();
        $user = User::factory()->create(['email' => 'ana@kudos.test']);

        $jar = [];
        $response = $this->browse('POST', '/api/login', $jar, [
            'email' => 'ana@kudos.test', 'password' => 'password', 'remember' => true,
        ])->assertOk();

        $recaller = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === $this->recallerName());
        $this->assertNotNull($recaller);
        $this->assertSame(now()->addDays(30)->getTimestamp(), $recaller->getExpiresTime());
        $this->assertTrue($recaller->isHttpOnly());
        $this->assertNotNull($user->fresh()->remember_token);

        // Solo con la cookie de "Recordarme" (la sesión caducó): vuelve a entrar.
        $recallerOnly = [$this->recallerName() => $jar[$this->recallerName()]];
        $this->browse('GET', '/api/profile/minimal', $recallerOnly)
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    public function test_recordarme_tiene_que_ser_booleano(): void
    {
        User::factory()->create(['email' => 'ana@kudos.test']);

        $jar = [];
        $this->browse('POST', '/api/login', $jar, ['email' => 'ana@kudos.test', 'password' => 'password', 'remember' => 'quizas'])
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['remember']]]);
    }

    public function test_una_cuenta_baneada_no_abre_sesion(): void
    {
        $user = User::factory()->create([
            'email' => 'ana@kudos.test',
            'is_banned' => true,
            'banned_until' => null,
            'ban_reason' => 'Spam reiterado',
        ]);

        $jar = [];
        $this->browse('POST', '/api/login', $jar, ['email' => 'ana@kudos.test', 'password' => 'password', 'remember' => true])
            ->assertForbidden()
            ->assertJsonPath('error.details.ban_reason', 'Spam reiterado');

        $this->assertArrayNotHasKey($this->recallerName(), $jar);
        $this->assertSame(0, $this->sessionRowsOf($user->id));
        $this->assertSame($user->remember_token, $user->fresh()->remember_token);
        $this->browse('GET', '/api/profile/minimal', $jar)->assertUnauthorized();
    }

    public function test_credenciales_incorrectas_no_abren_sesion(): void
    {
        $user = User::factory()->create(['email' => 'ana@kudos.test']);

        $jar = [];
        $this->browse('POST', '/api/login', $jar, ['email' => 'ana@kudos.test', 'password' => 'incorrecta'])
            ->assertStatus(401);

        $this->assertSame(0, $this->sessionRowsOf($user->id));
        $this->browse('GET', '/api/profile/minimal', $jar)->assertUnauthorized();
    }

    public function test_logout_cierra_solo_la_sesion_actual(): void
    {
        $user = User::factory()->create(['email' => 'ana@kudos.test']);
        $phone = $this->loginFromFrontend('ana@kudos.test', remember: true);
        $laptop = $this->loginFromFrontend('ana@kudos.test', remember: true);
        $rememberToken = $user->fresh()->remember_token;

        $this->browse('POST', '/api/logout', $phone)->assertOk();

        $this->assertArrayNotHasKey($this->recallerName(), $phone);
        $this->browse('GET', '/api/profile/minimal', $phone)->assertUnauthorized();
        $this->assertSame(1, $this->sessionRowsOf($user->id));

        // El otro dispositivo sigue dentro, también con su "Recordarme".
        $this->assertSame($rememberToken, $user->fresh()->remember_token);
        $this->browse('GET', '/api/profile/minimal', $laptop)->assertOk();
        $laptopRecaller = [$this->recallerName() => $laptop[$this->recallerName()]];
        $this->browse('GET', '/api/profile/minimal', $laptopRecaller)->assertOk();
    }

    public function test_el_login_desde_el_frontend_no_emite_token(): void
    {
        $user = User::factory()->create(['email' => 'ana@kudos.test']);
        $jar = [];

        $this->browse('POST', '/api/login', $jar, ['email' => 'ana@kudos.test', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonMissingPath('data.access_token');
        $this->assertSame(0, $user->tokens()->count());

        $this->browse('POST', '/api/logout', $jar)->assertOk();

        $this->assertSame(0, $this->sessionRowsOf($user->id));
    }

    public function test_con_la_sesion_abierta_el_login_y_el_alta_dan_409_en_json(): void
    {
        $user = User::factory()->create(['email' => 'ana@kudos.test']);
        $jar = $this->loginFromFrontend('ana@kudos.test');

        // El middleware 'guest' de Laravel respondería con un 302 a la portada, que la SPA no entiende.
        $this->browse('POST', '/api/login', $jar, ['email' => 'ana@kudos.test', 'password' => 'password'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'already_authenticated');
        $this->browse('POST', '/api/register', $jar, [
            'username' => 'otra', 'password' => 'password-larga-1',
            'password_confirmation' => 'password-larga-1', 'accept_privacy' => true, 'age_confirmation' => true,
        ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'already_authenticated');

        $this->assertFalse(User::where('username', 'otra')->exists());
        // La sesión sigue abierta: el frontend decide si la cierra.
        $this->browse('GET', '/api/profile/minimal', $jar)->assertOk()->assertJsonPath('data.id', $user->id);
    }

    public function test_con_solo_la_cookie_de_recordarme_el_login_tambien_da_409(): void
    {
        User::factory()->create(['email' => 'ana@kudos.test']);
        $jar = $this->loginFromFrontend('ana@kudos.test', remember: true);
        $recallerOnly = [$this->recallerName() => $jar[$this->recallerName()]];

        $this->browse('POST', '/api/login', $recallerOnly, ['email' => 'ana@kudos.test', 'password' => 'password'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'already_authenticated');
    }

    public function test_con_la_sesion_el_listado_de_items_trae_el_voto_del_usuario(): void
    {
        $user = User::factory()->create(['email' => 'ana@kudos.test']);
        $item = $this->createItem($this->createCategory());
        Vote::factory()->byUser($user)->forItem($item)->rated(8)->create();
        $jar = $this->loginFromFrontend('ana@kudos.test');

        $this->browse('GET', '/api/items', $jar)
            ->assertOk()
            ->assertJsonPath('data.0.id', $item->id)
            ->assertJsonStructure(['data' => [['user_vote' => ['id']]]]);
    }

    public function test_un_admin_con_sesion_ve_el_detalle_de_un_item_inactivo(): void
    {
        $this->seedRolesAndPermissions();
        $admin = User::factory()->create(['email' => 'admin@kudos.test']);
        $admin->assignRole('admin');
        $item = $this->createItem($this->createCategory(), ['status' => Item::STATUS_INACTIVE]);
        $jar = $this->loginFromFrontend('admin@kudos.test');

        $this->browse('GET', "/api/items/{$item->id}", $jar)
            ->assertOk()
            ->assertJsonPath('data.id', $item->id);
    }
}
