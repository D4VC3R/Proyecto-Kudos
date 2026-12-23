<?php

namespace App\Jobs;

use App\Models\Item;
use App\Services\Items\ItemStatsService;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;

/**
 * Recalcula vote_count, vote_avg y bayes_score de un bloque de ítems. Lo encola items:recalculate-stats en la cola 'catalog'.
 */
class RecalculateItemStatsJob implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<int, string>  $itemIds  IDs de los ítems del bloque.
     */
    public function __construct(public array $itemIds)
    {
        $this->onQueue('catalog');
    }

    public function handle(ItemStatsService $itemStatsService): void
    {
        // Se ignoran los ítems borrados (soft delete) entre el encolado y la ejecución.
        $ids = Item::query()->whereKey($this->itemIds)->pluck('id');

        foreach ($ids as $id) {
            // Una transacción corta por ítem: el bloqueo de la fila dura solo su recálculo.
            DB::transaction(fn () => $itemStatsService->recalculate($id));
        }
    }
}
