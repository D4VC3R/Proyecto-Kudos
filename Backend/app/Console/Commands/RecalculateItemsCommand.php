<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Item;
use Illuminate\Console\Command;

/**
 * Encola por bloques el recálculo de los ítems de una categoría o de todas.
 * Solo encola: el trabajo lo hace el worker en la cola 'catalog' (el scheduler tiene 128M, ver docs/infra/produccion.md §2).
 */
abstract class RecalculateItemsCommand extends Command
{
    /**
     * @param  list<string>  $itemIds
     */
    abstract protected function queueChunk(array $itemIds): void;

    /**
     * @param  list<string>  $categoryIds
     */
    protected function beforeQueueing(array $categoryIds): void {}

    public function handle(): int
    {
        $slug = $this->option('category');
        $categoryIds = Category::query()->when($slug, fn ($query) => $query->where('slug', $slug))->pluck('id')->all();

        if ($slug && $categoryIds === []) {
            $this->error("No existe la categoría '{$slug}'.");

            return self::FAILURE;
        }

        $this->beforeQueueing($categoryIds);

        $jobs = 0;
        $items = 0;

        Item::query()
            ->select('id')
            ->when($slug, fn ($query) => $query->whereIn('category_id', $categoryIds))
            ->chunkById(max(1, (int) $this->option('chunk')), function ($chunk) use (&$jobs, &$items) {
                $this->queueChunk($chunk->modelKeys());
                $jobs++;
                $items += $chunk->count();
            });

        $this->info("Encolados {$jobs} jobs con {$items} ítems en la cola catalog.");

        return self::SUCCESS;
    }
}
