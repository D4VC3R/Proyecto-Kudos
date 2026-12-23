<?php

namespace App\Actions\Votes;

use App\Models\VoteImport;

/**
 * Cancela una importación sin confirmar y borra sus filas. Repetirla no hace nada.
 */
class CancelVoteImportAction
{
    public function execute(VoteImport $import): VoteImport
    {
        if (! $import->finish(VoteImport::STATUS_CANCELLED, VoteImport::UNCONFIRMED_STATUSES)) {
            $import->refresh();

            if ($import->status !== VoteImport::STATUS_CANCELLED) {
                abort(409, $import->status === VoteImport::STATUS_IMPORTING
                    ? 'Ya se están guardando las valoraciones: no se puede cancelar.'
                    : 'Esta importación ya ha terminado: no se puede cancelar.');
            }
        }

        return $import;
    }
}
