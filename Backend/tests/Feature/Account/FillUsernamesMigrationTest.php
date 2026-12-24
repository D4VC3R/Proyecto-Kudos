<?php

namespace Tests\Feature\Account;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Las migraciones que hacen opcional el correo, dan nombre de usuario a las cuentas que no lo tienen y se lo dicen.
 */
class FillUsernamesMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_22_000000_make_email_nullable_and_fill_username_in_users_table.php');
    }

    public function test_asigna_un_nombre_de_usuario_valido_y_unico_a_cada_cuenta(): void
    {
        $expected = [
            'María José Ñúñez' => 'maria_jose_nunez',
            'Ana' => 'ana',
            'ANA' => 'ana3', // «ana2» ya es de otra cuenta
            'Bo' => 'usuario_bo',
            '李' => 'usuario2', // sin nada aprovechable; «usuario» está reservado
            '!!' => 'usuario3',
            'Admin' => 'admin2', // reservado
            str_repeat('a', 40) => str_repeat('a', 30),
            str_repeat('a', 35) => str_repeat('a', 29).'2',
        ];
        // Entonces la cuenta aún tenía un nombre aparte y el de usuario era opcional
        (require database_path('migrations/2026_12_24_000001_drop_unused_columns_from_users_table.php'))->down();
        $existing = User::factory()->create(['name' => 'Ana', 'username' => 'ana2']);

        // Con antigüedad creciente: a igual nombre, el primero se queda sin número.
        $ids = [];
        foreach (array_keys($expected) as $position => $name) {
            $ids[$name] = User::factory()->create(['name' => $name, 'username' => null, 'created_at' => now()->subYear()->addDays($position)])->id;
        }

        $this->migration()->up();

        $usernames = DB::table('users')->pluck('username', 'id');
        $this->assertSame($expected, array_map(fn (string $id) => $usernames[$id], $ids));
        $this->assertSame('ana2', $usernames[$existing->id]);
    }

    public function test_avisa_de_su_nombre_una_vez_a_las_cuentas_con_correo(): void
    {
        $before = User::factory()->create(['username' => 'ana']);
        $new = User::factory()->create(['email' => null]);
        $migration = require database_path('migrations/2026_12_22_000001_notify_username_to_existing_users.php');

        $migration->up();

        $this->assertSame(0, $new->notifications()->count());
        $data = $before->notifications()->sole()->data;
        $this->assertSame('Tu nombre de usuario es ana', $data['title']);
        $this->assertSame('/profile', $data['url']);

        $migration->down();

        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_el_down_pone_un_correo_ficticio_a_las_cuentas_sin_correo(): void
    {
        $withEmail = User::factory()->create(['email' => 'ana@kudos.test']);
        $withoutEmail = User::factory()->create(['email' => null]);

        $this->migration()->down();

        $this->assertSame('ana@kudos.test', $withEmail->fresh()->email);
        $this->assertSame("{$withoutEmail->id}@sin-correo.invalid", $withoutEmail->fresh()->email);
        $this->expectException(QueryException::class);
        User::factory()->create(['email' => null]);
    }
}
