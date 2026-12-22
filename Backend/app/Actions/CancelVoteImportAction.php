<?php

namespace App\Actions;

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

            if ($import->status === VoteImport::STATUS_IMPORTING) {
                abort(409, 'Ya se están guardando las valoraciones: no se puede cancelar.');
            }

            $import->finish(VoteImport::STATUS_CANCELLED);

            return $import;
        });
    }
}
