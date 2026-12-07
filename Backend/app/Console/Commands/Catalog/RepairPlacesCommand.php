<?php

namespace App\Console\Commands\Catalog;

use App\Catalog\Providers\WikidataPlaceProvider;
use App\Jobs\Catalog\ImportCatalogItemJob;
use App\Models\Category;
use App\Models\Item;
use Illuminate\Console\Command;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Limpia los destinos ya cargados: retira (pasa a inactivo) los que no son destinos (condados, provincias, áreas
 * metropolitanas y municipios de México) y los duplicados (una ciudad y su municipio), y encola la reimportación de los
 * que no tienen foto o región. Es de un solo uso y lo lanza el humano tras el despliegue (docs/infra/produccion.md §8):
 * reimportar recupera la foto y la región, y lo retirado sigue inactivo (no se vuelve a importar).
 * Con --dry-run solo lista lo que haría. Si Wikidata falla no cambia nada.
 */
class RepairPlacesCommand extends Command
{
    protected $signature = 'catalog:repair-places {--dry-run : Lista lo que haría sin cambiar nada}';

    protected $description = 'Retira los destinos que no son destinos y los duplicados, y reimporta los que no tienen foto o región';

    private const REASON_OUT_OF_SCOPE = 'fuera del alcance';

    private const REASON_DUPLICATE = 'duplicado';

    public function handle(WikidataPlaceProvider $provider): int
    {
        $category = Category::query()->where('slug', WikidataPlaceProvider::CATEGORY_SLUG)->first();

        if ($category === null) {
            $this->info('La categoría destinos no existe; no hay nada que reparar.');

            return self::SUCCESS;
        }

        $items = Item::query()
            ->where('category_id', $category->id)
            ->where('status', Item::STATUS_ACTIVE)
            ->whereNotNull('wikidata_id')
            ->get();

        $cities = $items->filter(fn (Item $item) => ($item->attributes['kind'] ?? null) === WikidataPlaceProvider::KIND_CITY);

        try {
            $classes = $provider->classify($cities->pluck('wikidata_id')->all());
        } catch (StrayRequestException $e) {
            throw $e;
        } catch (HttpClientException|RuntimeException $e) {
            $this->error('No se pudo consultar Wikidata; no se ha cambiado nada. Vuelve a lanzarlo más tarde.');

            return self::FAILURE;
        }

        // Un QID que Wikidata no devuelve se conserva.
        $retired = $cities
            ->filter(fn (Item $item) => ($classes[$item->wikidata_id]['in_scope'] ?? true) === false)
            ->mapWithKeys(fn (Item $item) => [$item->wikidata_id => self::REASON_OUT_OF_SCOPE]);

        $candidates = $cities
            ->reject(fn (Item $item) => $retired->has($item->wikidata_id))
            ->map(fn (Item $item) => [
                'qid' => $item->wikidata_id,
                'name' => $item->name,
                'country' => $item->attributes['country'] ?? null,
                'lat' => $item->attributes['coordinates']['lat'] ?? null,
                'lng' => $item->attributes['coordinates']['lng'] ?? null,
                'is_city' => $classes[$item->wikidata_id]['is_city'] ?? false,
                'population' => $item->attributes['population'] ?? null,
            ])
            ->values()
            ->all();

        foreach (WikidataPlaceProvider::duplicates($candidates) as $qid) {
            $retired->put($qid, self::REASON_DUPLICATE);
        }

        $outOfScope = $retired->filter(fn (string $reason) => $reason === self::REASON_OUT_OF_SCOPE)->count();
        $duplicates = $retired->count() - $outOfScope;

        $toRetire = $items->filter(fn (Item $item) => $retired->has($item->wikidata_id));
        $remaining = $items->reject(fn (Item $item) => $retired->has($item->wikidata_id));
        $withoutPhoto = $remaining->filter(fn (Item $item) => empty($item->images));
        $withoutRegion = $remaining->filter(fn (Item $item) => ($item->attributes['kind'] ?? null) === WikidataPlaceProvider::KIND_CITY
            && ! array_key_exists('region', (array) $item->attributes));
        $toEnqueue = $withoutPhoto->merge($withoutRegion)->unique('id');

        $this->table(
            ['QID', 'Nombre', 'País', 'Motivo'],
            $toRetire->map(fn (Item $item) => [
                $item->wikidata_id, $item->name, $item->attributes['country'] ?? '', $retired[$item->wikidata_id],
            ])->values()->all(),
        );

        $summary = "{$toRetire->count()} destinos ({$outOfScope} fuera del alcance y {$duplicates} duplicados) y %s {$toEnqueue->count()} importaciones ({$withoutPhoto->count()} sin foto y {$withoutRegion->count()} sin región).";

        if ($this->option('dry-run')) {
            $this->info('Simulación: se retirarían '.sprintf($summary, 'se encolarían'));

            return self::SUCCESS;
        }

        foreach ($toRetire as $item) {
            $item->status = Item::STATUS_INACTIVE;
            $item->save();

            Log::warning('Catálogo: se retira un destino.', [
                'item_id' => $item->id, 'qid' => $item->wikidata_id, 'reason' => $retired[$item->wikidata_id],
            ]);
        }

        foreach ($toEnqueue as $item) {
            ImportCatalogItemJob::dispatch(WikidataPlaceProvider::CATEGORY_SLUG, $item->wikidata_id);
        }

        $this->info('Se han retirado '.sprintf($summary, 'se han encolado'));

        return self::SUCCESS;
    }
}
