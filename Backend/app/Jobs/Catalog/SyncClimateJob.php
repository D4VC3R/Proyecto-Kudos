<?php

namespace App\Jobs\Catalog;

use App\Catalog\Clients\NasaPowerClient;
use App\Catalog\Providers\WikidataPlaceProvider;
use App\Models\Item;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use UnexpectedValueException;

/**
 * Guarda el clima mensual de un destino sin tocar el resto de la ficha. Lo encola catalog:sync-climate. Cola 'catalog'.
 */
class SyncClimateJob implements ShouldBeUnique, ShouldQueue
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

    public function handle(NasaPowerClient $power, WikidataPlaceProvider $places): void
    {
        // Termina sin reintentos ni error: el destino sigue pendiente y lo recoge el siguiente catalog:sync-climate.
        if ($power->isPaused()) {
            return;
        }

        $item = Item::query()->find($this->itemId);

        if ($item === null) {
            return;
        }

        $attributes = $item->getAttribute('attributes');

        // Las coordenadas de un país son las de su centro, que puede ser un desierto o una sierra: cuenta la capital.
        $point = $attributes['kind'] === WikidataPlaceProvider::KIND_COUNTRY
            ? $places->capitalCoordinates($item->wikidata_id)
            : $attributes['coordinates'];

        try {
            $climate = $point !== null ? $power->climate($point['lat'], $point['lng']) : null;
        } catch (UnexpectedValueException $e) {
            // Una respuesta que no se entiende no se arregla reintentando.
            $this->fail($e);

            return;
        }

        // Sin tocar updated_at, como en SyncWatchProvidersJob. La fecha se guarda también sin clima, para no repetir la consulta.
        Item::withoutTimestamps(fn () => $item->update([
            'climate' => $climate,
            'climate_synced_at' => now(),
        ]));
    }
}
