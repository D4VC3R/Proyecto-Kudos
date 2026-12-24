<?php

namespace App\Console\Commands\Catalog;

use App\Catalog\Providers\WikidataPlaceProvider;
use App\Jobs\Catalog\SyncClimateJob;
use App\Models\Item;
use Illuminate\Console\Command;

/**
 * Encola el clima de los destinos activos con coordenadas que aún no se ha consultado. Los que fallan siguen pendientes.
 */
class SyncClimateCommand extends Command
{
    protected $signature = 'catalog:sync-climate';

    protected $description = 'Encola el clima mensual de los destinos que aún no lo tienen en la cola catalog';

    public function handle(): int
    {
        $ids = Item::query()
            ->active()
            ->whereRelation('category', 'slug', WikidataPlaceProvider::CATEGORY_SLUG)
            ->whereNotNull('attributes->coordinates')
            ->whereNull('climate_synced_at')
            ->limit(config('catalog.climate.batch'))
            ->pluck('id');

        $ids->each(fn (string $id) => SyncClimateJob::dispatch($id));

        $this->info("Encolado el clima de {$ids->count()} destinos en la cola catalog.");

        return self::SUCCESS;
    }
}
