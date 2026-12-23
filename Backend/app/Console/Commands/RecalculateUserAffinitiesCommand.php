<?php

namespace App\Console\Commands;

use App\Jobs\RecalculateUserAffinitiesJob;
use App\Models\User;
use App\Services\Social\UserAffinityService;
use Illuminate\Console\Command;

/**
 * Encola por bloques el cálculo de las personas afines de quienes han cambiado sus votos o su wishlist.
 * Solo encola: el trabajo lo hace el worker en la cola 'catalog' (el scheduler tiene 128M, ver docs/infra/produccion.md §2).
 */
class RecalculateUserAffinitiesCommand extends Command
{
    private const CHUNK = 100;

    protected $signature = 'affinities:recalculate
        {--all : Todos los usuarios; hace falta al cambiar la fórmula o config/affinity.php}';

    protected $description = 'Encola el cálculo de las personas afines de cada usuario en la cola catalog';

    public function handle(UserAffinityService $affinities): int
    {
        $userIds = $this->option('all') ? User::query()->pluck('id') : $affinities->outdatedUserIds();

        $chunks = $userIds->chunk(self::CHUNK);
        $chunks->each(fn ($ids) => RecalculateUserAffinitiesJob::dispatch($ids->values()->all()));

        $this->info("Encolados {$chunks->count()} jobs con {$userIds->count()} usuarios en la cola catalog.");

        return self::SUCCESS;
    }
}
