<?php

namespace Tests\Feature\Site;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

class ScheduleTest extends TestCase
{
    /** Las tareas de routes/console.php, salvo las de items:recalculate-*, que comprueban los tests de esos comandos. */
    private const EXPECTED = [
        'affinities:recalculate' => '0 2 * * *',
        'conversations:prune' => '30 2 * * *',
        'reported-messages:prune' => '35 2 * * *',
        'notifications:prune' => '40 2 * * *',
        'imports:prune' => '45 2 * * *',
        'queue:prune-failed --hours=720' => '50 2 * * *',
        'connection-breaks:prune' => '55 2 * * *',
        'catalog:fetch-new --all' => '0 4 * * *',
        'catalog:sync-people' => '30 4 * * *',
        'catalog:refresh' => '0 5 * * *',
        'catalog:purge-stale' => '30 5 * * 0',
        'catalog:sync-relations' => '30 5 * * 2',
        'wishlist:notify-releases' => '0 6 * * *',
        'catalog:sync-watch-providers' => '30 6 * * *',
        'catalog:sync-climate' => '0 7 * * *',
        'catalog:sync-place-photos' => '30 7 * * *',
    ];

    public function test_cada_tarea_esta_programada_a_su_hora_y_sin_solaparse(): void
    {
        // schedule:list carga routes/console.php, donde se registra la programación.
        Artisan::call('schedule:list');
        $events = collect(app(Schedule::class)->events())
            ->reject(fn ($event) => str_contains($event->command ?? '', 'items:recalculate-'));

        $this->assertEquals(
            self::EXPECTED,
            $events->mapWithKeys(fn ($event) => [
                $event->description ?? Str::after($event->command, "'artisan' ") => $event->expression,
            ])->all(),
        );
        $this->assertTrue($events->every->withoutOverlapping);
    }
}
