<?php

namespace Tests\Feature\Users;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithUsers;
use Tests\TestCase;

/**
 * Campos de /profile/minimal que el frontend fusiona en la sesión al arrancar: verificación del correo y rol.
 */
class MinimalProfileSessionTest extends TestCase
{
    use InteractsWithUsers, RefreshDatabase;

    public function test_el_perfil_minimo_incluye_la_verificacion_y_el_rol(): void
    {
        $this->actingAsUser();

        $response = $this->getJson('/api/profile/minimal')
            ->assertOk()
            ->assertJsonPath('data.role', 'user')
            ->assertJsonPath('data.is_admin', false);

        $this->assertNotNull($response->json('data.email_verified_at'));
    }

    public function test_el_perfil_minimo_marca_al_administrador(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/profile/minimal')
            ->assertOk()
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.is_admin', true);
    }

    public function test_el_perfil_minimo_sigue_cerrado_a_las_cuentas_sin_verificar(): void
    {
        // El frontend conserva la sesión tal cual cuando recibe este 403.
        $this->actingAsUser(['email_verified_at' => null]);

        $this->getJson('/api/profile/minimal')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'forbidden');
    }
}
