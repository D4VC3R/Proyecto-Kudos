<?php

namespace Tests\Concerns;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

/**
 * Helpers para crear usuarios autenticados, sembrar los roles y hacer afines a dos personas en los tests.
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
     * Crea un usuario y lo autentica con Sanctum. No le asigna rol: el registro de la app tampoco lo hace.
     */
    protected function actingAsUser(array $attrs = []): User
    {
        $user = User::factory()->create($attrs);
        Sanctum::actingAs($user);

        return $user;
    }

    /**
     * Crea un usuario con el rol 'admin', sin autenticarlo: para las policies y las sesiones o tokens reales.
     */
    protected function createAdmin(array $attrs = []): User
    {
        $this->seedRoles();

        return User::factory()->create($attrs)->assignRole('admin');
    }

    protected function actingAsAdmin(array $attrs = []): User
    {
        $admin = $this->createAdmin($attrs);
        Sanctum::actingAs($admin);

        return $admin;
    }

    /**
     * Guarda que dos personas son afines, sin los votos que harían falta para que lo calcule el servicio.
     */
    protected function affine(User $user, User $other, int $percentage = 80): void
    {
        DB::table('user_affinities')->insert([
            'user_id' => $user->id, 'affine_user_id' => $other->id,
            'percentage' => $percentage, 'common' => 5, 'calculated_at' => now(),
        ]);
    }
}
