<?php

namespace App\Jobs\Concerns;

use App\Jobs\MatchVoteImportJob;
use App\Models\VoteImportRow;
use Closure;
use Throwable;

/**
 * Evita que una fila que siempre falla en la fuente externa pare la importación entera: agotados los intentos del job,
 * la deja fuera y sigue con las demás en otro job. Si fallan varias seguidas, da la fuente por caída y el job falla.
 */
trait SkipsFailingRows
{
    /** Filas seguidas que se dejan fuera antes de dar la fuente por caída con la siguiente. */
    private const MAX_SKIPPED_IN_A_ROW = 2;

    public function __construct(public string $voteImportId, public int $skippedInARow = 0) {}

    /**
     * @param  string  $skippedStatus  Estado de la fila si se agotan los intentos
     * @param  Closure(): void  $process
     * @return bool false si las demás filas siguen en otro job, ya encolado
     */
    private function processRow(VoteImportRow $row, string $skippedStatus, Closure $process): bool
    {
        $hadSkipped = $this->skippedInARow > 0;

        try {
            $process();
            $this->skippedInARow = 0;
        } catch (Throwable $e) {
            if ($this->attempts() < $this->tries || $this->skippedInARow >= self::MAX_SKIPPED_IN_A_ROW) {
                throw $e;
            }

            report($e);
            $row->update(['status' => $skippedStatus]);
            $this->skippedInARow++;
        }

        // Los intentos y la cuenta de fallos seguidos solo cambian de verdad en otro job: un reintento de este
        // recuperaría los valores con los que se encoló.
        if ($hadSkipped || $this->attempts() > 1) {
            $this->continueLater();

            return false;
        }

        return true;
    }

    private function continueLater(): void
    {
        self::dispatch($this->voteImportId, $this->skippedInARow)->delay(MatchVoteImportJob::PAUSE_SECONDS);
    }
}
