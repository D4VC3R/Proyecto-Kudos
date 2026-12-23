<?php

namespace Tests\Feature\Account;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithUsers;
use Tests\TestCase;

/**
 * Campos de /profile/minimal que el frontend fusiona en la sesión al arrancar.
 */
class MinimalProfileSessionTest extends TestCase
{
    use InteractsWithUsers, RefreshDatabase;

    public function test_el_perfil_minimo_incluye_el_rol(): void
    {
        $this->actingAsUser();

        $this->getJson('/api/profile/minimal')
            ->assertOk()
            ->assertJsonPath('data.role', 'user')
            ->assertJsonPath('data.is_admin', false);
    }

    public function test_el_perfil_minimo_marca_al_administrador(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/profile/minimal')
            ->assertOk()
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.is_admin', true);
    }
}
