<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Compara users.total_kudos con la suma de kudos_transactions y, con --fix, corrige los desajustes.
 */
class AuditKudosConsistencyCommand extends Command
{
    protected $signature = 'kudos:audit-consistency {--fix : Reconciliar users.total_kudos con el total del ledger}';

    protected $description = 'Audita y reconcilia users.total_kudos con kudos_transactions';

    public function handle(): int
    {
        $rows = DB::table('users')
            ->leftJoin('kudos_transactions as kt', 'users.id', '=', 'kt.user_id')
            ->selectRaw('users.id, users.username, users.total_kudos, COALESCE(SUM(kt.kudos_amount), 0) as ledger_total')
            ->groupBy('users.id', 'users.username', 'users.total_kudos')
            ->orderBy('users.username')
            ->get();

        $mismatches = $rows->filter(fn ($row) => (int) $row->total_kudos !== (int) $row->ledger_total)->values();

        $this->info('Usuarios auditados: '.$rows->count());
        $this->line('Desajustes detectados: '.$mismatches->count());

        if ($mismatches->isEmpty()) {
            $this->info('¡Todo en orden! No se detectaron inconsistencias.');

            return self::SUCCESS;
        }

        $tableRows = $mismatches->map(fn ($row) => [
            $row->username,
            (int) $row->total_kudos,
            (int) $row->ledger_total,
            (int) $row->ledger_total - (int) $row->total_kudos,
        ])->all();

        $this->table(['username', 'cached_total', 'ledger_total', 'delta'], $tableRows);

        if (! $this->option('fix')) {
            $this->warn('Ejecuta el comando con --fix para ajustar los Kudos del usuario.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($mismatches) {
            foreach ($mismatches as $row) {
                DB::table('users')
                    ->where('id', $row->id)
                    ->update(['total_kudos' => (int) $row->ledger_total]);
            }
        });

        $this->info('Kudos restaurados correctamente.');

        return self::SUCCESS;
    }
}
