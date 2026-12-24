<?php

namespace App\Console\Commands\Catalog;

use App\Catalog\Support\Sources;
use App\Jobs\Catalog\PurgeStaleCatalogItemsJob;
use App\Models\Item;
use App\Models\Person;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;

/**
 * Encola la desactivación y limpieza de los ítems de TMDB sin refrescar en más de catalog.tmdb_max_age_days días
 * (términos de TMDB, pipeline §5). Incluye los ítems borrados. Los ítems sin fuente de TMDB no se tocan.
 * De los ítems solo encola: el trabajo lo hace el worker en la cola 'catalog' (el scheduler tiene 128M, ver docs/infra/produccion.md §2).
 * Las personas se purgan aquí, con dos consultas.
 */
class PurgeStaleCommand extends Command
{
    protected $signature = 'catalog:purge-stale';

    protected $description = 'Encola la desactivación y limpieza de los ítems de TMDB sin refrescar en más de 180 días';

    private const CHUNK = 200;

    public function handle(): int
    {
        $maxAge = config('catalog.tmdb_max_age_days');
        $cutoff = now()->subDays($maxAge);
        $jobs = 0;
        $items = 0;

        Item::withTrashed()
            ->select('id')
            ->whereHas('sources', fn ($q) => $q->where('provider', Sources::TMDB))
            ->where(fn ($q) => $q->whereNull('last_synced_at')->orWhere('last_synced_at', '<', $cutoff))
            ->chunkById(self::CHUNK, function ($chunk) use (&$jobs, &$items) {
                PurgeStaleCatalogItemsJob::dispatch($chunk->pluck('id')->all());
                $jobs++;
                $items += $chunk->count();
            });

        $this->info("Encolados {$jobs} jobs con {$items} ítems de TMDB sin refrescar en más de {$maxAge} días en la cola catalog.");

        $this->purgePeople($cutoff);

        return self::SUCCESS;
    }

    private function purgePeople(CarbonInterface $cutoff): void
    {
        $deleted = Person::query()->where('last_synced_at', '<', $cutoff)->orWhereDoesntHave('credits')->delete();

        // Siguen en el reparto de algún título al día, pero su ficha ha caducado. El slug se queda por si vuelve a tenerla.
        $emptied = Person::query()->where('profile_synced_at', '<', $cutoff)->update([
            'biography' => null,
            'biography_source' => null,
            'biography_url' => null,
            'birthday' => null,
            'deathday' => null,
            'place_of_birth' => null,
            'profile_synced_at' => null,
        ]);

        $this->info("Borradas {$deleted} personas y vaciadas {$emptied} fichas caducadas.");
    }
}
