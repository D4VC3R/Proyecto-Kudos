<?php

namespace App\Jobs;

use App\Catalog\CatalogProviderRegistry;
use App\Jobs\Catalog\ImportCatalogItemJob;
use App\Jobs\Concerns\SkipsFailingRows;
use App\Models\Item;
use App\Models\ItemSource;
use App\Models\User;
use App\Models\UserBadge;
use App\Models\Vote;
use App\Models\VoteImport;
use App\Models\VoteImportRow;
use App\Services\Account\BadgeService;
use App\Services\Account\KudosService;
use App\Services\Social\UserAffinityService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Guarda los votos de una importación confirmada: primero los de títulos que ya están en Kudos y después los de los
 * que faltan, que crea de uno en uno. Trabaja por tramos, como MatchVoteImportJob.
 *
 * Una fila sin nota es un título pendiente: entra en la wishlist solo si no había ningún voto.
 *
 * No usa EmitVoteAction: los votos importados no dan kudos, y las medias se recalculan una sola vez al final.
 */
class ImportVotesJob implements ShouldQueue
{
    use Queueable, SkipsFailingRows;

    private const CHUNK = 100;

    /** Ítems por job de recálculo, como items:recalculate-stats. */
    private const STATS_CHUNK = 200;

    public int $tries = 5;

    public array $backoff = [30, 120, 300, 600];

    public int $timeout = 170;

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
                $process = fn () => $this->createItem($registry, $import, $missing);

                if (! $this->processRow($missing, VoteImportRow::STATUS_NOT_IMPORTED, $process)) {
                    return;
                }
            } else {
                $this->finish($import, VoteImport::STATUS_COMPLETED);

                return;
            }
        } while (now()->lt($deadline));

        $this->continueLater();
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

            $idsByStatus = [];

            foreach ($rows as $row) {
                $vote = $votes[$row->item_id] ?? new Vote(['user_id' => $import->user_id, 'item_id' => $row->item_id]);

                if (! $votable->has($row->item_id)) {
                    $status = VoteImportRow::STATUS_NOT_IMPORTED;
                } elseif ($row->rating === null ? $vote->exists : in_array($vote->type, Vote::RATED_TYPES, true)) {
                    $status = VoteImportRow::STATUS_ALREADY_RATED;
                } else {
                    $vote->fill($row->rating === null
                        ? ['type' => Vote::TYPE_WANT, 'imported_at' => now()]
                        : [
                            'type' => Vote::TYPE_VOTE,
                            'rating' => (int) round($row->rating * 100 / $import->scale),
                            'imported_at' => now(),
                        ])->save();
                    $votes->put($row->item_id, $vote);
                    $status = VoteImportRow::STATUS_IMPORTED;
                }

                $idsByStatus[$status][] = $row->id;
            }

            foreach ($idsByStatus as $status => $ids) {
                $import->rows()->whereKey($ids)->update(['status' => $status]);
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

        if ($itemId === null && $import->created_items < config('kudos.imports.max_new_items')) {
            ImportCatalogItemJob::dispatchSync($row->category, $row->external_id);
            $itemId = $source->value('item_id');
            $import->increment('created_items', $itemId === null ? 0 : 1);
        }

        $row->update($itemId === null ? ['status' => VoteImportRow::STATUS_NOT_IMPORTED] : ['item_id' => $itemId]);
    }

    private function finish(VoteImport $import, string $status): void
    {
        $import->rows()->where('status', VoteImportRow::STATUS_IMPORTED)->whereNotNull('rating')->pluck('item_id')
            ->chunk(self::STATS_CHUNK)
            ->each(fn ($itemIds) => RecalculateItemStatsJob::dispatch($itemIds->values()->all()));

        // En la misma transacción: una importación cerrada no vuelve a pasar por aquí.
        DB::transaction(function () use ($import, $status) {
            if (! $import->finish($status)) {
                return;
            }

            $user = User::findOrFail($import->user_id);

            if ($import->isFirstCompleted()) {
                app(KudosService::class)->processFirstImport($user);
            }

            // También si ha fallado: puede haber guardado ya parte de las notas.
            app(BadgeService::class)->award($user, [UserBadge::ALL_ROUNDER, UserBadge::GLOBETROTTER]);
        });

        app(UserAffinityService::class)->queue($import->user_id);
    }
}
