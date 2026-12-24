<?php

namespace App\Console\Commands\Catalog;

use App\Jobs\Catalog\SyncItemRelationsJob;
use App\Models\Item;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/** Encola la sincronización de las relaciones de todos los ítems con wikidata_id. */
class SyncRelationsCommand extends Command
{
    /** Ítems por job, y por tanto por petición a Wikidata. */
    private const CHUNK = 50;

    protected $signature = 'catalog:sync-relations';

    protected $description = 'Encola en la cola catalog la sincronización de las relaciones entre ítems con Wikidata';

    public function handle(): int
    {
        $total = 0;

        Item::query()
            ->whereNotNull('wikidata_id')
            ->select('id')
            ->chunkById(self::CHUNK, function (Collection $items) use (&$total) {
                SyncItemRelationsJob::dispatch($items->modelKeys());
                $total += $items->count();
            });

        $this->info("Encoladas las relaciones de {$total} ítems en la cola catalog.");

        return self::SUCCESS;
    }
}
