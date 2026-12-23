<?php

namespace Tests\Concerns;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

/**
 * Helpers para crear usuarios autenticados y sembrar los roles en los tests.
 */
trait InteractsWithUsers
{
    /**
     * Siembra los roles 'admin' y 'user' (las rutas de admin y algunas policies los necesitan).
     */
    protected function seedRoles(): void
    {
        if (Role::query()->exists()) {
            return;
        }

        // Sanctum::actingAs() cambia el guard por defecto a 'sanctum'; los roles deben crearse
        // con el guard 'web', como cuando se siembran desde la consola.
        $guard = config('auth.defaults.guard');
        config(['auth.defaults.guard' => 'web']);

        try {
            $this->seed(RoleSeeder::class);
        } finally {
            config(['auth.defaults.guard' => $guard]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Crea un usuario sin ban y lo autentica con Sanctum.
     * No le asigna rol: el registro de la app tampoco lo hace.
     */
    protected function actingAsUser(array $attrs = []): User
    {
        $user = User::factory()->create(array_merge([
            'is_banned' => false,
        ], $attrs));

        Sanctum::actingAs($user);

        return $user;
    }

    /**
     * Crea un usuario con el rol 'admin' y lo autentica con Sanctum.
     */
    protected function actingAsAdmin(array $attrs = []): User
    {
        $this->seedRoles();

        $admin = $this->actingAsUser($attrs);
        $admin->assignRole('admin');

        return $admin;
    }
}
