<?php

namespace App\Console\Commands;

use App\Jobs\RecalculateItemStatsJob;
use App\Services\Items\ItemStatsService;

class RecalculateItemStatsCommand extends RecalculateItemsCommand
{
    protected $signature = 'items:recalculate-stats
        {--category= : Slug de la categoría (por defecto, todas)}
        {--chunk=200 : Número de ítems por job}';

    protected $description = 'Encola el recálculo de vote_count, vote_avg y bayes_score de los ítems en la cola catalog';

    /** La media de cada categoría (C del ranking bayesiano) tiene que estar al día antes de encolar nada. */
    protected function beforeQueueing(array $categoryIds): void
    {
        foreach ($categoryIds as $categoryId) {
            app(ItemStatsService::class)->refreshCategoryMean($categoryId);
        }
    }

    protected function queueChunk(array $itemIds): void
    {
        RecalculateItemStatsJob::dispatch($itemIds);
    }
}
