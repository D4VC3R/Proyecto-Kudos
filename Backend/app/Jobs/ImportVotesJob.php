<?php

namespace App\Jobs;

use App\Catalog\CatalogProviderRegistry;
use App\Jobs\Catalog\ImportCatalogItemJob;
use App\Models\Item;
use App\Models\ItemSource;
use App\Models\Vote;
use App\Models\VoteImport;
use App\Models\VoteImportRow;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Guarda los votos de una importación confirmada: primero los de títulos que ya están en Kudos y después los de los
 * que faltan, que crea de uno en uno. Trabaja por tramos, como MatchVoteImportJob.
 *
 * No usa EmitVoteAction: los votos importados no dan kudos, y las medias se recalculan una sola vez al final.
 */
class ImportVotesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    private const CHUNK = 100;

    /** Ítems por job de recálculo, como items:recalculate-stats. */
    private const STATS_CHUNK = 200;

    /** Títulos seguidos que se dejan sin importar antes de dar la fuente por caída. */
    private const MAX_SKIPPED_IN_A_ROW = 2;

    public int $tries = 5;

    public array $backoff = [30, 120, 300, 600];

    public int $timeout = 170;

    public function __construct(public string $voteImportId, public int $skippedInARow = 0) {}

    public function handle(CatalogProviderRegistry $registry): void
    {
        $import = VoteImport::query()->where('status', VoteImport::STATUS_IMPORTING)->find($this->voteImportId);

        if ($import === null) {
            return;
        }

        $deadline = now()->addSeconds(MatchVoteImportJob::SLICE_SECONDS);

        do {
            $found = $import->rows()->where('status', VoteImportRow::STATUS_FOUND)->orderBy('position');
            $rows = (clone $found)->whereNotNull('item_id')->limit(self::CHUNK)->get();

            if ($rows->isNotEmpty()) {
                $this->storeVotes($import, $rows);
            } elseif ($missing = $found->first()) {
                try {
                    $this->createItem($registry, $import, $missing);
                } catch (Throwable $e) {
                    if ($this->attempts() < $this->tries || $this->skippedInARow >= self::MAX_SKIPPED_IN_A_ROW) {
                        throw $e;
                    }

                    // Agotados los intentos, un título que siempre falla no puede dejar fuera a los demás.
                    report($e);
                    $missing->update(['status' => VoteImportRow::STATUS_NOT_IMPORTED]);
                    self::dispatch($import->id, $this->skippedInARow + 1)->delay(MatchVoteImportJob::PAUSE_SECONDS);

                    return;
                }

                $this->skippedInARow = 0;

                // Los intentos son del título que falló: los siguientes empiezan de cero en otro job.
                if ($this->attempts() > 1) {
                    break;
                }
            } else {
                $this->finish($import, VoteImport::STATUS_COMPLETED);

                return;
            }
        } while (now()->lt($deadline));

        self::dispatch($import->id)->delay(MatchVoteImportJob::PAUSE_SECONDS);
    }

    public function failed(?Throwable $e): void
    {
        $import = VoteImport::query()->find($this->voteImportId);

        if ($import !== null) {
            $import->rows()->where('status', VoteImportRow::STATUS_FOUND)->update(['status' => VoteImportRow::STATUS_NOT_IMPORTED]);
            $this->finish($import, VoteImport::STATUS_FAILED);
        }
    }

    /**
     * @param  Collection<int, VoteImportRow>  $rows
     */
    private function storeVotes(VoteImport $import, Collection $rows): void
    {
        DB::transaction(function () use ($import, $rows) {
            // Los ítems se bloquean antes de leer los votos y siempre en el mismo orden, como al emitir un voto.
            $votable = Item::query()->visible()->whereKey($rows->pluck('item_id'))->orderBy('id')->lockForUpdate()->pluck('id')->flip();
            $votes = Vote::query()->where('user_id', $import->user_id)->whereIn('item_id', $rows->pluck('item_id'))->get()->keyBy('item_id');

            foreach ($rows as $row) {
                $vote = $votes[$row->item_id] ?? new Vote(['user_id' => $import->user_id, 'item_id' => $row->item_id]);

                if (! $votable->has($row->item_id)) {
                    $row->update(['status' => VoteImportRow::STATUS_NOT_IMPORTED]);
                } elseif (in_array($vote->type, Vote::RATED_TYPES, true)) {
                    $row->update(['status' => VoteImportRow::STATUS_ALREADY_RATED]);
                } else {
                    $vote->fill([
                        'type' => Vote::TYPE_VOTE,
                        'rating' => (int) round($row->rating * 100 / $import->scale),
                        'imported_at' => now(),
                    ])->save();
                    $votes->put($row->item_id, $vote);
                    $row->update(['status' => VoteImportRow::STATUS_IMPORTED]);
                }
            }
        }, 3);
    }

    /**
     * Crea en Kudos el título de una fila, o la deja sin importar si la fuente ya no lo tiene o se ha llegado al máximo.
     */
    private function createItem(CatalogProviderRegistry $registry, VoteImport $import, VoteImportRow $row): void
    {
        $source = ItemSource::query()
            ->where('provider', $registry->forCategory($row->category)->key())
            ->where('external_id', $row->external_id);
        $itemId = $source->value('item_id');

        if ($itemId === null && $import->created_items < (int) config('kudos.imports.max_new_items', 500)) {
            ImportCatalogItemJob::dispatchSync($row->category, $row->external_id);
            $itemId = $source->value('item_id');
            $import->increment('created_items', $itemId === null ? 0 : 1);
        }

        $row->update($itemId === null ? ['status' => VoteImportRow::STATUS_NOT_IMPORTED] : ['item_id' => $itemId]);
    }

    private function finish(VoteImport $import, string $status): void
    {
        $import->rows()->where('status', VoteImportRow::STATUS_IMPORTED)->pluck('item_id')
            ->chunk(self::STATS_CHUNK)
            ->each(fn ($itemIds) => RecalculateItemStatsJob::dispatch($itemIds->values()->all()));

        $import->finish($status);
    }
}
