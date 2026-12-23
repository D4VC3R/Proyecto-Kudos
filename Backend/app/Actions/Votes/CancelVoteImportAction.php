<?php

namespace App\Actions\Votes;

use App\Models\VoteImport;
use Illuminate\Support\Facades\DB;

/**
 * Cancela una importación sin confirmar y borra sus filas. Repetirla no hace nada.
 */
class CancelVoteImportAction
{
    public function execute(VoteImport $import): VoteImport
    {
        return DB::transaction(function () use ($import) {
            $import = VoteImport::query()->lockForUpdate()->findOrFail($import->id);

            if (! in_array($import->status, [...VoteImport::UNCONFIRMED_STATUSES, VoteImport::STATUS_CANCELLED], true)) {
                abort(409, $import->status === VoteImport::STATUS_IMPORTING
                    ? 'Ya se están guardando las valoraciones: no se puede cancelar.'
                    : 'Esta importación ya ha terminado: no se puede cancelar.');
            }

            $import->finish(VoteImport::STATUS_CANCELLED);

            return $import;
        });
    }
}
