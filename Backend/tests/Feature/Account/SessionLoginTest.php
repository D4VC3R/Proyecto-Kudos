<?php

namespace Tests\Feature\Account;

use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BrowsesAsFrontend;
use Tests\Concerns\CreatesItems;
use Tests\TestCase;

/**
 * Login y logout del frontend con la cookie de sesión de Sanctum.
 */
class SessionLoginTest extends TestCase
{
    use BrowsesAsFrontend, CreatesItems, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFrontendSession();
        $this->user = User::factory()->create(['email' => 'ana@kudos.test']);
    }

    public function test_el_login_abre_una_sesion_que_autentica(): void
    {
        $jar = $this->loginFromFrontend('ana@kudos.test');

        $this->assertArrayHasKey(config('session.cookie'), $jar);
        $this->assertSame(1, $this->sessionRowsOf($this->user->id));
        $this->browse('GET', '/api/profile/minimal', $jar)
            ->assertOk()
            ->assertJsonPath('data.id', $this->user->id);
    }

    /** Si cambia el nombre se cierran todas las sesiones, y /privacidad lo cita. */
    public function test_la_cookie_de_sesion_se_llama_kudos_session(): void
    {
        $this->assertSame('kudos-session', config('session.cookie'));
    }

    public function test_el_login_cambia_el_id_de_la_sesion(): void
    {
        // La SPA ya tiene una sesión anónima (la abre /sanctum/csrf-cookie al cargar).
        $jar = [];
        $this->browse('GET', '/sanctum/csrf-cookie', $jar)->assertNoContent();
        $anonymous = $jar[config('session.cookie')];

        $this->browse('POST', '/api/login', $jar, ['username' => 'ana@kudos.test', 'password' => 'password'])->assertOk();

        $this->assertNotSame($anonymous, $jar[config('session.cookie')]);
        $this->assertFalse(DB::table('sessions')->where('id', $anonymous)->exists());
    }

    public function test_sin_recordarme_no_hay_cookie_de_larga_duracion(): void
    {
        $jar = $this->loginFromFrontend('ana@kudos.test');

        $this->assertArrayNotHasKey($this->recallerName(), $jar);
        $this->assertSame($this->user->remember_token, $this->user->fresh()->remember_token);
    }

    public function test_recordarme_dura_30_dias_y_abre_sesion_cuando_la_sesion_ya_no_existe(): void
    {
        $this->freezeTime();
        $jar = [];
        $response = $this->browse('POST', '/api/login', $jar, [
            'username' => 'ana@kudos.test', 'password' => 'password', 'remember' => true,
        ])->assertOk();

        $recaller = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === $this->recallerName());
        $this->assertNotNull($recaller);
        $this->assertSame(now()->addDays(30)->getTimestamp(), $recaller->getExpiresTime());
        $this->assertTrue($recaller->isHttpOnly());
        $this->assertNotNull($this->user->fresh()->remember_token);

        // Solo con la cookie de "Recordarme" (la sesión caducó): vuelve a entrar.
        $recallerOnly = [$this->recallerName() => $jar[$this->recallerName()]];
        $this->browse('GET', '/api/profile/minimal', $recallerOnly)
            ->assertOk()
            ->assertJsonPath('data.id', $this->user->id);
        // Y sigue dentro con la sesión que acaba de abrir.
        $this->browse('GET', '/api/profile/minimal', $recallerOnly)->assertOk();
        $this->assertSame(2, $this->sessionRowsOf($this->user->id));
    }

    public function test_recordarme_tiene_que_ser_booleano(): void
    {
        $jar = [];
        $this->browse('POST', '/api/login', $jar, ['username' => 'ana@kudos.test', 'password' => 'password', 'remember' => 'quizas'])
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['remember']]]);
    }

    public function test_una_cuenta_baneada_no_abre_sesion(): void
    {
        $this->user->forceFill(['is_banned' => true, 'ban_reason' => 'Spam reiterado'])->save();

        $jar = [];
        $this->browse('POST', '/api/login', $jar, ['username' => 'ana@kudos.test', 'password' => 'password', 'remember' => true])
            ->assertForbidden()
            ->assertJsonPath('error.details.ban_reason', 'Spam reiterado');

        $this->assertArrayNotHasKey($this->recallerName(), $jar);
        $this->assertSame(0, $this->sessionRowsOf($this->user->id));
        $this->assertSame($this->user->remember_token, $this->user->fresh()->remember_token);
        $this->browse('GET', '/api/profile/minimal', $jar)->assertUnauthorized();
    }

    public function test_credenciales_incorrectas_no_abren_sesion(): void
    {
        $jar = [];
        $this->browse('POST', '/api/login', $jar, ['username' => 'ana@kudos.test', 'password' => 'incorrecta'])
            ->assertStatus(401);

        $this->assertSame(0, $this->sessionRowsOf($this->user->id));
        $this->browse('GET', '/api/profile/minimal', $jar)->assertUnauthorized();
    }

    public function test_logout_cierra_solo_la_sesion_actual(): void
    {
        $phone = $this->loginFromFrontend('ana@kudos.test', remember: true);
        $laptop = $this->loginFromFrontend('ana@kudos.test', remember: true);
        $rememberToken = $this->user->fresh()->remember_token;

        $this->browse('POST', '/api/logout', $phone)->assertOk();

        $this->assertArrayNotHasKey($this->recallerName(), $phone);
        $this->browse('GET', '/api/profile/minimal', $phone)->assertUnauthorized();
        $this->assertSame(1, $this->sessionRowsOf($this->user->id));

        // El otro dispositivo sigue dentro, también con su "Recordarme".
        $this->assertSame($rememberToken, $this->user->fresh()->remember_token);
        $this->browse('GET', '/api/profile/minimal', $laptop)->assertOk();
        $laptopRecaller = [$this->recallerName() => $laptop[$this->recallerName()]];
        $this->browse('GET', '/api/profile/minimal', $laptopRecaller)->assertOk();
    }

    public function test_una_lectura_que_llega_despues_del_logout_no_vuelve_a_entrar_con_recordarme(): void
    {
        $jar = $this->loginFromFrontend('ana@kudos.test', remember: true);
        $sentBeforeLogout = $jar;

        $this->browse('POST', '/api/logout', $jar)->assertOk();
        // Lleva todavía la cookie de "Recordarme", y su respuesta deja en el navegador la sesión que abre.
        $this->browse('GET', '/api/profile/minimal', $sentBeforeLogout);
        $jar[config('session.cookie')] = $sentBeforeLogout[config('session.cookie')];

        $this->browse('GET', '/api/profile/minimal', $jar)->assertUnauthorized();
    }

    public function test_una_lectura_a_medias_durante_el_logout_no_vuelve_a_abrir_la_sesion(): void
    {
        $jar = $this->loginFromFrontend('ana@kudos.test');
        $sentBeforeLogout = $jar;
        // La lectura ha leído la sesión, pero la guarda cuando el logout ya ha acabado.
        $reading = $this->app['session']->driver('database');
        $reading->setId($jar[config('session.cookie')]);
        $reading->start();
        $this->assertTrue($reading->has(Auth::guard('web')->getName()));

        $this->browse('POST', '/api/logout', $jar)->assertOk();
        // Otra petición con la misma cookie crea de nuevo la fila, anónima.
        $late = $sentBeforeLogout;
        $this->browse('GET', '/api/profile/minimal', $late)->assertUnauthorized();
        $this->assertTrue(DB::table('sessions')->where('id', $reading->getId())->exists());
        $this->app->instance('session.store', $reading);
        $reading->save();

        $this->browse('GET', '/api/profile/minimal', $sentBeforeLogout)->assertUnauthorized();
        $this->assertSame(0, $this->sessionRowsOf($this->user->id));
    }

    public function test_pedir_la_cookie_csrf_no_vuelve_a_entrar_con_recordarme(): void
    {
        $jar = $this->loginFromFrontend('ana@kudos.test', remember: true);
        $recallerOnly = [$this->recallerName() => $jar[$this->recallerName()]];

        $this->browse('GET', '/sanctum/csrf-cookie', $recallerOnly)->assertNoContent();

        $this->assertSame(1, $this->sessionRowsOf($this->user->id));
    }

    public function test_con_la_sesion_abierta_el_login_y_el_alta_dan_409_en_json(): void
    {
        $jar = $this->loginFromFrontend('ana@kudos.test');

        // El middleware 'guest' de Laravel respondería con un 302 a la portada, que la SPA no entiende.
        $this->browse('POST', '/api/login', $jar, ['username' => 'ana@kudos.test', 'password' => 'password'])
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
        $this->browse('GET', '/api/profile/minimal', $jar)->assertOk()->assertJsonPath('data.id', $this->user->id);
    }

    public function test_con_solo_la_cookie_de_recordarme_el_login_tambien_da_409(): void
    {
        $jar = $this->loginFromFrontend('ana@kudos.test', remember: true);
        $recallerOnly = [$this->recallerName() => $jar[$this->recallerName()]];

        $this->browse('POST', '/api/login', $recallerOnly, ['username' => 'ana@kudos.test', 'password' => 'password'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'already_authenticated');
    }

    public function test_con_la_sesion_el_listado_de_items_trae_el_voto_del_usuario(): void
    {
        $item = $this->createItem($this->createCategory());
        Vote::factory()->byUser($this->user)->forItem($item)->rated(80)->create();
        $jar = $this->loginFromFrontend('ana@kudos.test');

        $this->browse('GET', '/api/items', $jar)
            ->assertOk()
            ->assertJsonPath('data.0.id', $item->id)
            ->assertJsonStructure(['data' => [['user_vote' => ['id']]]]);
    }

    public function test_un_admin_con_sesion_ve_el_detalle_de_un_item_inactivo(): void
    {
        $admin = $this->createAdmin(['email' => 'admin@kudos.test']);
        $item = $this->createItem($this->createCategory(), ['status' => Item::STATUS_INACTIVE]);
        $jar = $this->loginFromFrontend('admin@kudos.test');

        $this->browse('GET', "/api/items/{$item->id}", $jar)
            ->assertOk()
            ->assertJsonPath('data.id', $item->id);
    }
}
