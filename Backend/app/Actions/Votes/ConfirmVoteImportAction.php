<?php

namespace App\Actions\Votes;

use App\Jobs\ImportVotesJob;
use App\Models\VoteImport;

/**
 * Confirma una importación y empieza a guardar los votos en segundo plano. Repetirla no hace nada.
 */
class ConfirmVoteImportAction
{
    public function execute(VoteImport $import): VoteImport
    {
        // Condicional: de dos confirmaciones a la vez, solo una encola el job.
        $confirmed = VoteImport::query()->whereKey($import->id)->where('status', VoteImport::STATUS_READY)
            ->update(['status' => VoteImport::STATUS_IMPORTING]);

        if ($confirmed > 0) {
            ImportVotesJob::dispatch($import->id);
        }

        $import->refresh();

        if (! in_array($import->status, [VoteImport::STATUS_IMPORTING, VoteImport::STATUS_COMPLETED], true)) {
            abort(409, $import->status === VoteImport::STATUS_MATCHING
                ? 'Todavía estamos buscando los títulos. Espera a que termine para confirmar.'
                : 'Esta importación ya no se puede confirmar.');
        }

        return $import;
    }
}
