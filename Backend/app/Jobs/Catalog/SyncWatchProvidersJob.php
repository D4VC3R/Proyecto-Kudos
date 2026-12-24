<?php

namespace App\Jobs\Catalog;

use App\Catalog\CatalogProviderRegistry;
use App\Catalog\Providers\AbstractTmdbProvider;
use App\Catalog\Support\Sources;
use App\Models\Item;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use UnexpectedValueException;

/**
 * Actualiza las plataformas de una película o serie sin tocar el resto de la ficha. Lo encola
 * catalog:sync-watch-providers. Cola 'catalog'.
 */
class SyncWatchProvidersJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public int $timeout = 120;

    /** El candado de unicidad dura como mucho una hora aunque el worker muera a mitad. */
    public int $uniqueFor = 3600;

    public function __construct(public string $itemId)
    {
        $this->onQueue('catalog');
    }

    public function uniqueId(): string
    {
        return $this->itemId;
    }

    public function handle(CatalogProviderRegistry $registry): void
    {
        $item = Item::query()->find($this->itemId);

        if ($item === null) {
            return;
        }

        /** @var AbstractTmdbProvider $provider */
        $provider = $registry->forCategory($item->category->slug);
        $externalId = $item->sources()->where('provider', Sources::TMDB)->where('is_primary', true)->value('external_id');

        try {
            $platforms = $provider->fetchWatchProviders($externalId);
        } catch (UnexpectedValueException $e) {
            // Una respuesta que no se entiende no se arregla reintentando.
            $this->fail($e);

            return;
        }

        // Sin tocar updated_at: es la fecha del sitemap, y la ficha no ha cambiado.
        Item::withoutTimestamps(fn () => $item->update([
            'watch_providers' => $platforms,
            'watch_providers_synced_at' => now(),
        ]));
    }
}
