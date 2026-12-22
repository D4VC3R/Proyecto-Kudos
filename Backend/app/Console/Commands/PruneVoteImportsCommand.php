<?php

namespace App\Console\Commands;

use App\Models\VoteImport;
use Illuminate\Console\Command;

/**
 * Cierra las importaciones de valoraciones abandonadas y borra sus filas; el resumen se conserva.
 */
class PruneVoteImportsCommand extends Command
{
    protected $signature = 'imports:prune';

    protected $description = 'Borra las filas de las importaciones de valoraciones que no se han confirmado ni cancelado en su plazo';

    public function handle(): int
    {
        $expired = VoteImport::query()
            ->whereIn('status', VoteImport::UNCONFIRMED_STATUSES)
            ->where('created_at', '<', now()->subDays((int) config('kudos.imports.retention_days', 7)))
            ->get()
            // Otra vez el estado, ya con el bloqueo: se puede confirmar entre la consulta y el cierre.
            ->filter(fn (VoteImport $import) => $import->finish(VoteImport::STATUS_EXPIRED, VoteImport::UNCONFIRMED_STATUSES))
            ->count();

        $this->info("Importaciones caducadas: {$expired}.");

        return self::SUCCESS;
    }
}
