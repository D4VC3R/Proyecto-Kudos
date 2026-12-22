<?php

namespace App\Jobs;

use App\Jobs\Concerns\SkipsFailingRows;
use App\Models\Vote;
use App\Models\VoteImport;
use App\Models\VoteImportRow;
use App\Services\Imports\VoteImportMatcher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Busca los títulos de una importación. Trabaja por tramos cortos y se vuelve a encolar con una pausa: 10.000 filas
 * pueden necesitar decenas de miles de peticiones, y así los avisos y la cola 'catalog' avanzan entre un tramo y otro.
 * Va en 'default' porque en 'catalog' esperaría horas detrás de la carga nocturna.
 */
class MatchVoteImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SkipsFailingRows;

    public const SLICE_SECONDS = 30;

    public const PAUSE_SECONDS = 5;

    private const CHUNK = 50;

    public int $tries = 5;

    /** Lo que ya se ha buscado queda guardado: un reintento sigue por la fila que falló. */
    public array $backoff = [30, 120, 300, 600];

    /** El tramo más lo que puede tardar la última fila; por debajo del retry_after de la cola (180 s). */
    public int $timeout = 170;

    public function handle(VoteImportMatcher $matcher): void
    {
        $import = VoteImport::query()->where('status', VoteImport::STATUS_MATCHING)->find($this->voteImportId);

        if ($import === null) {
            return;
        }

        $votes = Vote::query()->where('user_id', $import->user_id)->pluck('type', 'item_id');
        $ratings = $votes->intersect(Vote::RATED_TYPES);
        $deadline = now()->addSeconds(self::SLICE_SECONDS);

        do {
            $rows = $import->rows()->where('status', VoteImportRow::STATUS_PENDING)->orderBy('position')->limit(self::CHUNK)->get();

            if ($rows->isEmpty()) {
                // Condicional: si se ha cancelado mientras tanto, no se vuelve a abrir.
                VoteImport::query()->whereKey($import->id)->where('status', VoteImport::STATUS_MATCHING)
                    ->update(['status' => VoteImport::STATUS_READY]);

                return;
            }

            foreach ($rows as $row) {
                $process = fn () => $row->update($matcher->match($row, ($row->rating === null ? $votes : $ratings)->all()));

                if (! $this->processRow($row, VoteImportRow::STATUS_NOT_FOUND, $process)) {
                    return;
                }

                if (now()->gte($deadline)) {
                    break;
                }
            }
        } while (now()->lt($deadline));

        $this->continueLater();
    }

    public function failed(?Throwable $e): void
    {
        VoteImport::query()->find($this->voteImportId)?->finish(VoteImport::STATUS_FAILED);
    }
}
