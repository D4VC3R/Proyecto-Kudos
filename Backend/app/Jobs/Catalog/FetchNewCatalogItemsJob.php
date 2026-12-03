<?php

namespace App\Jobs\Catalog;

use App\Catalog\CatalogProviderRegistry;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemSource;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Pide al proveedor de una categoría sus novedades y populares (fetchNew) y encola un ImportCatalogItemJob
 * por cada external_id: fetchNew() devuelve fichas parciales y la completa la da fetch() (F1-03).
 * Lo encola catalog:fetch-new; va en el worker y no en el scheduler, que tiene 128M (pipeline §5). Cola 'catalog'.
 * El límite cuenta solo los ítems nuevos: los que ya existen en la categoría (borrados incluidos) se descartan con una
 * consulta por bloque de candidatos, y su refresco lo hace catalog:refresh. Se sigue pidiendo al proveedor hasta reunir
 * `limit` nuevos o hasta que pare (su MAX_PAGES o el fin del listado).
 */
class FetchNewCatalogItemsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Valores explícitos para no depender de las opciones del worker (--tries, --backoff, --timeout). */
    public int $tries = 3;

    public array $backoff = [30, 120];

    // Si casi todo lo popular ya existe, TMDB recorre hasta sus 500 páginas en serie; por debajo del retry_after de 180 s de config/queue.php.
    public int $timeout = 170;

    // Candidatos que se comprueban contra item_sources en cada consulta (una página de IGDB, dos y media de TMDB).
    private const KNOWN_CHECK_BATCH = 50;

    public function __construct(public string $categorySlug, public int $limit)
    {
        $this->onQueue('catalog');
    }

    public function handle(CatalogProviderRegistry $registry): void
    {
        if ($this->limit <= 0) {
            return;
        }

        $provider = $registry->forCategory($this->categorySlug);
        $categoryId = Category::query()->where('slug', $this->categorySlug)->value('id');
        $queued = 0;
        $batch = [];

        // Sin tope en el proveedor: el límite cuenta solo los nuevos, y el proveedor para solo (MAX_PAGES o fin del listado).
        foreach ($provider->fetchNew(PHP_INT_MAX) as $data) {
            $batch[] = $data->externalId;

            if (count($batch) < self::KNOWN_CHECK_BATCH) {
                continue;
            }

            $queued += $this->queueNew($provider->key(), $categoryId, $batch, $this->limit - $queued);
            $batch = [];

            if ($queued >= $this->limit) {
                return;
            }
        }

        if ($batch !== []) {
            $this->queueNew($provider->key(), $categoryId, $batch, $this->limit - $queued);
        }
    }

    /**
     * Encola la importación de los candidatos que aún no existen en la categoría, hasta $max.
     *
     * @param  list<string>  $externalIds
     * @return int los encolados
     */
    private function queueNew(string $providerKey, ?string $categoryId, array $externalIds, int $max): int
    {
        $known = ItemSource::query()
            ->where('provider', $providerKey)
            ->whereIn('external_id', $externalIds)
            ->whereIn('item_id', Item::withTrashed()->select('id')->where('category_id', $categoryId))
            ->pluck('external_id')
            ->flip();

        $queued = 0;

        foreach ($externalIds as $id) {
            if ($queued >= $max) {
                break;
            }

            if ($known->has($id)) {
                continue;
            }

            ImportCatalogItemJob::dispatch($this->categorySlug, $id);
            $queued++;
        }

        return $queued;
    }
}
