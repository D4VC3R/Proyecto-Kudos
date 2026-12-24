<?php

namespace Tests\Feature\Account;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * La migración que borra el nombre aparte, la fecha de verificación del correo y los tokens de contraseña.
 */
class DropUnusedUserColumnsMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_down_recupera_las_columnas_con_lo_que_se_puede_calcular(): void
    {
        $user = User::factory()->create(['username' => 'ana_99', 'created_at' => '2026-01-01 00:00:00']);
        $migration = require database_path('migrations/2026_12_24_000001_drop_unused_columns_from_users_table.php');

        $migration->down();

        $row = DB::table('users')->find($user->id);
        $this->assertSame('ana_99', $row->name);
        $this->assertSame('2026-01-01 00:00:00', $row->email_verified_at);
        $this->assertTrue(Schema::hasTable('password_reset_tokens'));

        $migration->up();

        $this->assertFalse(Schema::hasColumns('users', ['name']) || Schema::hasColumns('users', ['email_verified_at']));
        $this->assertFalse(Schema::hasTable('password_reset_tokens'));
        $this->assertSame('ana_99', $user->fresh()->username);
    }
}
