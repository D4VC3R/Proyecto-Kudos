<?php

namespace App\Jobs\Catalog;

use App\Catalog\CatalogProviderRegistry;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemSource;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\LazyCollection;

/**
 * Pide al proveedor de una categoría sus novedades y populares (fetchNew) y encola un ImportCatalogItemJob
 * por cada external_id.
 * Lo encola catalog:fetch-new; va en el worker y no en el scheduler, que tiene 128M (pipeline §5). Cola 'catalog'.
 * El límite cuenta solo los ítems nuevos: los que ya existen en la categoría (borrados incluidos) se descartan con una
 * consulta por bloque de candidatos, y su refresco lo hace catalog:refresh. Se sigue pidiendo al proveedor hasta reunir
 * `limit` nuevos o hasta que pare (su MAX_PAGES o el fin del listado).
 */
class FetchNewCatalogItemsJob implements ShouldQueue
{
    use Queueable;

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
        $pending = $this->limit;

        // El límite cuenta solo los nuevos: se recorre el listado hasta reunirlos o hasta que el proveedor lo acabe.
        foreach (LazyCollection::make(fn () => $provider->fetchNew())->chunk(self::KNOWN_CHECK_BATCH, false) as $ids) {
            $known = ItemSource::query()
                ->where('provider', $provider->key())
                ->whereIn('external_id', $ids->all())
                ->whereIn('item_id', Item::withTrashed()->select('id')->where('category_id', $categoryId))
                ->pluck('external_id')
                ->all();
            $new = array_slice(array_diff($ids->all(), $known), 0, $pending);

            foreach ($new as $id) {
                ImportCatalogItemJob::dispatch($this->categorySlug, $id);
            }

            $pending -= count($new);

            if ($pending <= 0) {
                return;
            }
        }
    }
}
