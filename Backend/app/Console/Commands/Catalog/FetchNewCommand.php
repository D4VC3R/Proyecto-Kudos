<?php

namespace App\Console\Commands\Catalog;

use App\Catalog\CatalogProviderRegistry;
use App\Jobs\Catalog\FetchNewCatalogItemsJob;
use App\Models\Category;
use Illuminate\Console\Command;

/**
 * Encola la importación de novedades y populares de una o de todas las categorías con proveedor.
 * Solo encola: no llama a TMDB; el trabajo lo hace el worker en la cola 'catalog' (el scheduler tiene 128M, ver docs/infra/produccion.md §2).
 * Salvo las categorías de carga manual (catalog.categories.{slug}.manual_fetch_new, como destinos): con --all se
 * omiten y con --category el listado se hace en el proceso del comando (dura minutos y el worker corta a los 60 s).
 */
class FetchNewCommand extends Command
{
    protected $signature = 'catalog:fetch-new
        {--category= : Slug de la categoría (peliculas, series…)}
        {--all : Todas las categorías activas con proveedor, salvo las de carga manual (destinos y música)}
        {--limit= : Máximo de ítems nuevos por categoría (por defecto, CATALOG_IMPORT_LIMIT)}';

    protected $description = 'Encola la importación de novedades y populares del catálogo en la cola catalog';

    public function handle(CatalogProviderRegistry $registry): int
    {
        $slug = $this->option('category');
        $all = (bool) $this->option('all');
        $hasSlug = is_string($slug) && $slug !== '';

        if ($all === $hasSlug) {
            $this->error('Indica --category=<slug> o --all (solo una de las dos).');

            return self::FAILURE;
        }

        $raw = $this->option('limit') ?? config('catalog.import_limit');
        $limit = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($limit === false) {
            $this->error('--limit debe ser un entero positivo.');

            return self::FAILURE;
        }

        if (! $all && ! $registry->has($slug)) {
            $this->error("La categoría '{$slug}' no tiene proveedor de catálogo.");

            return self::FAILURE;
        }

        $queued = 0;

        foreach ($all ? $registry->categorySlugs() : [$slug] as $categorySlug) {
            $isActive = Category::query()->where('slug', $categorySlug)->value('is_active');

            $skipReason = match (true) {
                $all && $this->isManual($categorySlug) => "se carga a mano con --category={$categorySlug}",
                $isActive === null => 'no existe la categoría',
                $all && ! $isActive => 'la categoría está inactiva',
                default => null,
            };

            if ($skipReason !== null) {
                $this->warn("Se omite '{$categorySlug}': {$skipReason}.");

                continue;
            }

            if (! $isActive) {
                // Petición explícita: se encola igualmente (útil para preparar una categoría antes de activarla).
                $this->warn("La categoría '{$categorySlug}' está inactiva; se encola igualmente.");
            }

            $this->fetchNew($categorySlug, $limit);
            $queued++;
        }

        if ($queued === 0) {
            $this->error('No se ha encolado ninguna categoría.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function fetchNew(string $categorySlug, int $limit): void
    {
        if (! $this->isManual($categorySlug)) {
            FetchNewCatalogItemsJob::dispatch($categorySlug, $limit);
            $this->info("Encolada la importación de novedades de '{$categorySlug}' (hasta {$limit} ítems) en la cola catalog.");

            return;
        }

        // El listado (una consulta SPARQL por país) dura minutos y el worker corta a los 60 s:
        // se hace aquí y solo se encolan las importaciones (ImportCatalogItemJob, cola catalog).
        $this->info("Listando '{$categorySlug}' en este proceso (puede tardar varios minutos)…");
        FetchNewCatalogItemsJob::dispatchSync($categorySlug, $limit);
        $this->info("Encoladas las importaciones de '{$categorySlug}' (hasta {$limit} ítems) en la cola catalog.");
    }

    /** Categoría que se carga a mano (destinos y música): fuera de --all y con el listado en este proceso. */
    private function isManual(string $slug): bool
    {
        return config("catalog.categories.{$slug}.manual_fetch_new") === true;
    }
}
