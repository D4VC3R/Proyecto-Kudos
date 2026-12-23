<?php

namespace App\Console\Commands;

use App\Jobs\RecalculateItemQualityJob;

class RecalculateItemQualityCommand extends RecalculateItemsCommand
{
    protected $signature = 'items:recalculate-quality
        {--category= : Slug de la categoría (por defecto, todas)}
        {--chunk=200 : Número de ítems por job}';

    protected $description = 'Encola el recálculo de quality_score de los ítems en la cola catalog';

    protected function queueChunk(array $itemIds): void
    {
        RecalculateItemQualityJob::dispatch($itemIds);
    }
}
