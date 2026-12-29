<?php

namespace App\Console\Commands\Catalog;

use App\Catalog\Providers\WikidataPlaceProvider;
use App\Jobs\Catalog\SyncPlacePhotosJob;
use App\Models\Item;
use Illuminate\Console\Command;

/**
 * Encola las fotos de los destinos activos con coordenadas que aún no se han buscado o se buscaron hace
 * catalog.places.photos.refresh_days días. Los que fallan siguen pendientes.
 */
class SyncPlacePhotosCommand extends Command
{
    protected $signature = 'catalog:sync-place-photos';

    protected $description = 'Encola la búsqueda de la galería y de una portada mejor de los destinos en la cola catalog';

    /** Repartidos, para no saturar el buscador de Commons ni ocupar la cola ni la cuota de Wikimedia de los demás jobs. */
    private const SECONDS_BETWEEN_PLACES = 30;

    public function handle(): int
    {
        $ids = Item::query()
            ->active()
            ->whereRelation('category', 'slug', WikidataPlaceProvider::CATEGORY_SLUG)
            ->whereNotNull('attributes->coordinates')
            ->where(fn ($query) => $query
                ->whereNull('gallery_synced_at')
                ->orWhere('gallery_synced_at', '<', now()->subDays(config('catalog.places.photos.refresh_days'))))
            ->orderByRaw('gallery_synced_at ASC NULLS FIRST')
            ->orderByDesc('popularity')
            ->limit(config('catalog.places.photos.batch'))
            ->pluck('id');

        $ids->each(fn (string $id, int $index) => SyncPlacePhotosJob::dispatch($id)->delay($index * self::SECONDS_BETWEEN_PLACES));

        $this->info("Encoladas las fotos de {$ids->count()} destinos en la cola catalog.");

        return self::SUCCESS;
    }
}
