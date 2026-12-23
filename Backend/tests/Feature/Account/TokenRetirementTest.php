<?php

namespace Tests\Feature\Account;

use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * El login ya no emite tokens de Sanctum: no se programa su purga y la migración borra los que quedaban.
 */
class TokenRetirementTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_purga_de_tokens_ya_no_esta_programada(): void
    {
        // schedule:list carga routes/console.php, donde se registra la programación.
        Artisan::call('schedule:list');
        $events = collect(app(Schedule::class)->events());

        $this->assertNotEmpty($events);
        $this->assertNull($events->first(fn ($e) => str_contains((string) $e->command, 'sanctum:prune-expired')));
    }

    public function test_la_migracion_borra_los_tokens_que_quedaban(): void
    {
        $user = User::factory()->create();
        $user->createToken('web');
        $user->createToken('movil');

        $migration = require database_path('migrations/2026_12_14_000000_delete_personal_access_tokens.php');
        $migration->up();

        $this->assertSame(0, DB::table('personal_access_tokens')->count());
        $this->assertSame(1, User::count());
    }
}
