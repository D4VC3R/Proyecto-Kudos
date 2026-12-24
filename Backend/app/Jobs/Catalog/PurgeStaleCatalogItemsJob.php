<?php

namespace App\Jobs\Catalog;

use App\Catalog\Providers\AbstractTmdbProvider;
use App\Catalog\Support\Sources;
use App\Models\Item;
use App\Services\Media\MediaStorage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

/**
 * Red de seguridad de los términos de TMDB (pipeline §5): un ítem de TMDB sin refrescar en más de
 * catalog.tmdb_max_age_days días pasa a inactivo, pierde los datos procedentes de TMDB (sinopsis de TMDB,
 * atributos, popularidad, galería, tráiler, plataformas y personas) y se borran sus imágenes de TMDB del disco y de
 * `images`. Conserva el nombre, el título original, la fecha, el slug y las fuentes (identifican el ítem, que puede
 * tener votos), y lo que no viene de TMDB (descripción de Wikipedia/Wikidata o manual, imágenes propias). Incluye los ítems borrados.
 * Lo encola catalog:purge-stale. Cola 'catalog'.
 */
class PurgeStaleCatalogItemsJob implements ShouldQueue
{
    use Queueable;

    /** Solo base de datos y disco, pero en lotes de ítems. */
    public int $tries = 3;

    public array $backoff = [30, 120];

    public int $timeout = 120;

    /** @param  list<string>  $itemIds */
    public function __construct(public array $itemIds)
    {
        $this->onQueue('catalog');
    }

    public function handle(MediaStorage $storage): void
    {
        $maxAge = config('catalog.tmdb_max_age_days');
        $cutoff = now()->subDays($maxAge);

        $items = Item::withTrashed()
            ->whereKey($this->itemIds)
            ->whereHas('sources', fn ($q) => $q->where('provider', Sources::TMDB))
            ->get();

        foreach ($items as $item) {
            // Se comprueba otra vez: puede haberse refrescado entre el comando y el job.
            if ($item->last_synced_at !== null && $item->last_synced_at->greaterThanOrEqualTo($cutoff)) {
                continue;
            }

            $this->purge($item, $storage, $maxAge);
        }
    }

    private function purge(Item $item, MediaStorage $storage, int $maxAge): void
    {
        $item->credits()->delete();

        $images = array_values(array_filter((array) $item->images, 'is_array'));
        [$purged, $kept] = Arr::partition($images, $this->isTmdbImage(...));

        foreach ($item->ownImagePaths($purged) as $path) {
            $storage->delete($path);
        }

        if ($purged !== []) {
            $kept = collect($kept)->values()->map(fn (array $entry, int $index) => [...$entry, 'order' => $index])->all();
        }

        $item->images = $kept;
        $item->status = Item::STATUS_INACTIVE;
        // setAttribute: $item->attributes es la propiedad interna de Eloquent.
        $item->setAttribute('attributes', []);
        $item->popularity = 0;
        $item->gallery = null;
        $item->trailer = null;
        $item->watch_providers = null;
        $item->watch_providers_synced_at = null;

        if ($item->description_source === Sources::TMDB) {
            $item->description = null;
            $item->description_source = null;
            $item->description_url = null;
        }

        // Si no hay nada que cambiar (ya purgado), no se guarda ni se registra: el job es idempotente.
        if (! $item->isDirty()) {
            return;
        }

        $item->save(); // el hook saving recalcula quality_score

        Log::warning('Catálogo: ítem de TMDB sin refrescar en más de '.$maxAge.' días; se desactiva y se vacían sus datos de TMDB.', [
            'item_id' => $item->id,
            'last_synced_at' => $item->last_synced_at?->toIso8601String(),
            'images_deleted' => count($purged),
        ]);
    }

    /** @param  array<string, mixed>  $entry */
    private function isTmdbImage(array $entry): bool
    {
        $source = $entry['source_url'] ?? null;

        return is_string($source) && str_starts_with($source, AbstractTmdbProvider::SITE_URL.'/');
    }
}
