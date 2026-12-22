<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Tests\Concerns\BrowsesAsFrontend;
use Tests\Concerns\InteractsWithUsers;
use Tests\TestCase;

/**
 * Cerrar todas las sesiones de un usuario: borra sus filas de `sessions`, rota remember_token (o la
 * cookie de "Recordarme" volvería a abrir sesión) y revoca sus tokens.
 */
class SessionRevocationTest extends TestCase
{
    use BrowsesAsFrontend, InteractsWithUsers, RefreshDatabase;

    private User $user;

    /** @var array<string, string> */
    private array $phone;

    /** @var array<string, string> */
    private array $laptop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFrontendSession();

        // Dos dispositivos con "Recordarme".
        $this->user = User::factory()->create(['email' => 'ana@kudos.test', 'email_verified_at' => now()]);
        $this->phone = $this->loginFromFrontend('ana@kudos.test', remember: true);
        $this->laptop = $this->loginFromFrontend('ana@kudos.test', remember: true);
        $this->assertSame(2, $this->sessionRowsOf($this->user->id));
    }

    public function test_recordarme_abre_sesion_antes_de_revocar(): void
    {
        // Comprobación del propio test: sin revocar, la cookie de "Recordarme" sola sí abre sesión.
        $recallerOnly = [$this->recallerName() => $this->laptop[$this->recallerName()]];

        $this->browse('GET', '/api/profile/minimal', $recallerOnly)->assertOk();
    }

    public function test_logout_all_cierra_todos_los_dispositivos_tambien_el_actual(): void
    {
        $rememberToken = $this->user->fresh()->remember_token;

        $this->browse('POST', '/api/logout-all', $this->phone)->assertOk();

        $this->assertArrayNotHasKey($this->recallerName(), $this->phone);

        $this->assertAllSessionsRevoked($rememberToken);
        $this->assertDeviceLoggedOut($this->phone);
    }

    public function test_el_admin_cierra_todas_las_sesiones_del_usuario(): void
    {
        $rememberToken = $this->user->fresh()->remember_token;
        $this->actingAsAdmin();

        $this->postJson("/api/admin/users/{$this->user->id}/sessions/revoke")
            ->assertOk()
            ->assertJsonPath('meta.revoked_tokens', 2);

        $this->assertAllSessionsRevoked($rememberToken);
    }

    public function test_el_baneo_cierra_todas_las_sesiones(): void
    {
        $rememberToken = $this->user->fresh()->remember_token;
        $this->actingAsAdmin();

        $this->patchJson("/api/admin/users/{$this->user->id}/ban", ['days' => 7, 'reason' => 'Spam reiterado'])
            ->assertOk();

        $this->assertAllSessionsRevoked($rememberToken);
    }

    public function test_restablecer_la_contrasena_cierra_todas_las_sesiones(): void
    {
        $rememberToken = $this->user->fresh()->remember_token;
        $token = Password::broker()->createToken($this->user);

        $this->postJson('/api/reset-password', [
            'token' => $token,
            'email' => $this->user->email,
            'password' => 'NuevaClave123!',
            'password_confirmation' => 'NuevaClave123!',
        ])->assertOk();

        $this->assertAllSessionsRevoked($rememberToken);
    }

    public function test_recuperar_la_cuenta_con_el_codigo_cierra_todas_las_sesiones(): void
    {
        $rememberToken = $this->user->fresh()->remember_token;

        $this->postJson('/api/recover', [
            'username' => $this->user->username,
            'recovery_code' => $this->user->issueRecoveryCode(),
            'password' => 'NuevaClave123!',
            'password_confirmation' => 'NuevaClave123!',
        ])->assertOk();

        $this->assertAllSessionsRevoked($rememberToken);
    }

    public function test_borrar_la_cuenta_no_deja_sesiones_del_usuario(): void
    {
        $this->browse('DELETE', '/api/profile', $this->phone, ['password' => 'password'])->assertOk();

        // Tampoco la de la propia petición, que se vuelve a guardar al responder; y el navegador borra
        // la cookie de "Recordarme".
        $this->assertSame(0, $this->sessionRowsOf($this->user->id));
        $this->assertArrayNotHasKey($this->recallerName(), $this->phone);
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
        $this->assertDeviceLoggedOut($this->phone);
        $this->assertDeviceLoggedOut($this->laptop);
    }

    public function test_el_recuento_del_admin_cuenta_las_sesiones_abiertas(): void
    {
        // Una sesión caducada que la lotería aún no ha borrado y una anónima: no cuentan.
        DB::table('sessions')->insert([
            ['id' => 'caducada', 'user_id' => $this->user->id, 'payload' => '', 'last_activity' => now()->subMinutes(config('session.lifetime') + 1)->getTimestamp()],
            ['id' => 'anonima', 'user_id' => null, 'payload' => '', 'last_activity' => now()->getTimestamp()],
        ]);
        $this->actingAsAdmin();

        $this->getJson("/api/admin/users/{$this->user->id}")
            ->assertOk()
            ->assertJsonPath('data.sessions_count', 2);
    }

    /**
     * Ninguna fila de `sessions` ni token del usuario, remember_token rotado y ningún dispositivo
     * vuelve a entrar, tampoco con la cookie de "Recordarme".
     */
    private function assertAllSessionsRevoked(string $previousRememberToken): void
    {
        $this->assertSame(0, $this->sessionRowsOf($this->user->id));
        $this->assertSame(0, $this->user->tokens()->count());
        $this->assertNotSame($previousRememberToken, $this->user->fresh()->remember_token);

        $this->assertDeviceLoggedOut($this->laptop);
    }
}
