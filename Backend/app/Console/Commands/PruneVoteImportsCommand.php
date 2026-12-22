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
            ->whereIn('status', VoteImport::ACTIVE_STATUSES)
            ->where('created_at', '<', now()->subDays((int) config('kudos.imports.retention_days', 7)))
            ->get()
            ->filter(fn (VoteImport $import) => $import->finish(VoteImport::STATUS_EXPIRED))
            ->count();

        $this->info("Importaciones caducadas: {$expired}.");

        return self::SUCCESS;
    }
}
