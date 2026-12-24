<?php

namespace App\Console\Commands\Catalog;

use App\Catalog\Support\Sources;
use App\Jobs\Catalog\SyncWatchProvidersJob;
use App\Models\Item;
use Illuminate\Console\Command;

/**
 * Encola las plataformas de las películas y series activas que no las tienen consultadas o que las consultaron hace
 * catalog.watch_providers.refresh_days días.
 */
class SyncWatchProvidersCommand extends Command
{
    protected $signature = 'catalog:sync-watch-providers';

    protected $description = 'Encola la actualización de las plataformas donde ver cada película y serie en la cola catalog';

    public function handle(): int
    {
        // Por día y no por hora: con la hora, lo consultado minutos después de esta tarea esperaría un día más.
        $cutoff = now()->subDays(config('catalog.watch_providers.refresh_days'))->endOfDay();

        $ids = Item::query()
            ->active()
            ->whereHas('sources', fn ($q) => $q->where('provider', Sources::TMDB)->where('is_primary', true))
            ->where(fn ($q) => $q->whereNull('watch_providers_synced_at')->orWhere('watch_providers_synced_at', '<=', $cutoff))
            ->orderByRaw('watch_providers_synced_at asc nulls first')
            ->limit(config('catalog.watch_providers.batch'))
            ->pluck('id');

        $ids->each(fn (string $id) => SyncWatchProvidersJob::dispatch($id));

        $this->info("Encoladas las plataformas de {$ids->count()} títulos en la cola catalog.");

        return self::SUCCESS;
    }
}
