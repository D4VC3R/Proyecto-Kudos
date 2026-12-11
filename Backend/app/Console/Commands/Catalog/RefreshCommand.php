<?php

namespace App\Console\Commands\Catalog;

use App\Catalog\CatalogProviderRegistry;
use App\Jobs\Catalog\ImportCatalogItemJob;
use App\Models\Category;
use App\Models\Item;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Encola el refresco de los ítems del catálogo sincronizados hace más de N días, los más antiguos primero.
 * Solo encola: el trabajo lo hace el worker en la cola 'catalog' (el scheduler tiene 128M, ver docs/infra/produccion.md §2).
 * Incluye los ítems inactivos (siguen inactivos: el importador no toca el status) y excluye los borrados.
 * El lote por defecto sale de catalog.refresh_batch, y así lo usa la orden programada.
 * Con --category y --older-than=0 reimporta una categoría entera, por ejemplo para regenerar sus imágenes cuando cambia el tamaño que se pide al proveedor.
 */
class RefreshCommand extends Command
{
    protected $signature = 'catalog:refresh
        {--older-than= : Días desde la última sincronización (por defecto, catalog.refresh_older_than_days = 150, o el de la categoría: destinos, 90; 0 = todos)}
        {--category= : Solo esta categoría (slug con proveedor: peliculas, series, videojuegos o destinos)}
        {--batch= : Máximo de ítems que se encolan en esta ejecución (por defecto, catalog.refresh_batch = 1000)}';

    protected $description = 'Encola el refresco de los ítems del catálogo sincronizados hace más de N días en la cola catalog';

    public function handle(CatalogProviderRegistry $registry): int
    {
        $olderThanOption = $this->option('older-than');
        $olderThan = filter_var(
            $olderThanOption ?? config('catalog.refresh_older_than_days', 150),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0]]
        );
        $batch = filter_var(
            $this->option('batch') ?? config('catalog.refresh_batch', 1000),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($olderThan === false || $batch === false) {
            $this->error('--older-than debe ser un entero mayor o igual que 0, y --batch, un entero positivo.');

            return self::FAILURE;
        }

        // Aquí no se filtra por is_active: los términos de TMDB obligan a refrescar también lo que no se muestra.
        $slugs = array_values(array_filter($registry->categorySlugs(), fn ($slug) => $registry->has($slug)));
        $only = $this->option('category');

        if ($only !== null) {
            if (! in_array($only, $slugs, true)) {
                $this->error("La categoría {$only} no tiene proveedor de catálogo.");

                return self::FAILURE;
            }

            $slugs = [$only];
        }

        $categories = Category::query()->whereIn('slug', $slugs)->pluck('slug', 'id');

        // Umbral por categoría (destinos, por ejemplo, trimestral); --older-than lo fija para todas.
        $thresholds = $categories->map(fn (string $slug) => $olderThanOption === null
            ? max(1, (int) config("catalog.categories.{$slug}.refresh_older_than_days", $olderThan))
            : $olderThan);
        $cutoffs = $thresholds->map(fn (int $days) => now()->subDays($days));

        $stale = Item::query()
            ->whereIn('category_id', $categories->keys())
            ->whereHas('sources', fn ($q) => $q->where('is_primary', true))
            ->where(function ($q) use ($cutoffs) {
                foreach ($cutoffs as $categoryId => $cutoff) {
                    $q->orWhere(fn ($q) => $q->where('category_id', $categoryId)
                        ->where(fn ($q) => $q->whereNull('last_synced_at')->orWhere('last_synced_at', '<', $cutoff)));
                }
            });

        $pending = (clone $stale)->count();

        $items = $stale
            ->with(['sources' => fn ($q) => $q->where('is_primary', true)])
            ->orderByRaw('last_synced_at asc nulls first')
            ->orderBy('id')
            ->limit($batch)
            ->get(['id', 'category_id', 'last_synced_at']);

        $queued = 0;

        foreach ($items as $item) {
            $source = $item->sources->first();

            if ($source === null) {
                continue;
            }

            ImportCatalogItemJob::dispatch($categories[$item->category_id], $source->external_id);
            $queued++;
        }

        $this->info("Encolados {$queued} ítems para refrescar en la cola catalog ({$this->describeThresholds($categories, $thresholds, $olderThan)}).");

        if ($pending > $batch) {
            $left = $pending - $batch;

            Log::warning('Catálogo: quedan ítems sin refrescar tras este lote; sube --batch si el número crece.', [
                'pending' => $left,
                'batch' => $batch,
                'older_than_days' => $categories->values()->combine($thresholds->values())->all(),
            ]);
            $this->warn("Quedan {$left} ítems pendientes de refrescar.");
        }

        return self::SUCCESS;
    }

    /**
     * Describe el umbral aplicado: uno solo si todas las categorías comparten el mismo y, si no, el de cada una.
     *
     * @param  Collection<string, string>  $categories  slug por id de categoría
     * @param  Collection<string, int>  $thresholds  días por id de categoría
     */
    private function describeThresholds(Collection $categories, Collection $thresholds, int $default): string
    {
        if ($thresholds->unique()->count() <= 1) {
            return 'sincronizados hace más de '.($thresholds->first() ?? $default).' días';
        }

        $perCategory = $thresholds
            ->mapWithKeys(fn (int $days, string $categoryId) => [$categories[$categoryId] => $days])
            ->sortKeys()
            ->map(fn (int $days, string $slug) => "{$slug} {$days}")
            ->implode(', ');

        return "umbral en días por categoría: {$perCategory}";
    }
}
