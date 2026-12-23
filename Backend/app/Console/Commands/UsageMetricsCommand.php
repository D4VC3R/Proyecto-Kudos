<?php

namespace App\Console\Commands;

use App\Services\Site\UsageMetricsService;
use Illuminate\Console\Command;

/**
 * Muestra en tablas las métricas de uso de producto/vision.md §4.
 * Solo lee de la base de datos: no escribe nada ni usa analítica externa.
 */
class UsageMetricsCommand extends Command
{
    private const MAX_DAYS = 365;

    protected $signature = 'kudos:metrics
        {--days=7 : Días naturales del periodo, contando hoy (1-'.self::MAX_DAYS.')}';

    protected $description = 'Muestra las métricas de uso (usuarios activos, votos por día, cobertura de valoraciones, listas y parte social)';

    public function handle(UsageMetricsService $metrics): int
    {
        $raw = (string) $this->option('days');
        if (! ctype_digit($raw) || (int) $raw < 1 || (int) $raw > self::MAX_DAYS) {
            $this->error('La opción --days debe ser un número entero entre 1 y '.self::MAX_DAYS.'.');

            return self::FAILURE;
        }
        $days = (int) $raw;

        $summary = $metrics->summary($days);
        $coverage = $summary['rating_coverage'];
        $lists = $summary['lists'];
        $soulmates = $summary['soulmates'];

        $this->info(sprintf(
            'Métricas de uso: últimos %d días (del %s al %s)',
            $days,
            $summary['from']->toDateString(),
            $summary['until']->toDateString()
        ));

        $this->table(['Métrica', 'Valor'], [
            ['Usuarios activos (votan o comentan)', $summary['active_users']],
            ['Ítems visibles', $coverage['items']],
            [sprintf('Ítems con al menos %d valoraciones', $coverage['min_ratings']), $coverage['rated_items']],
            [sprintf('Porcentaje de ítems con al menos %d valoraciones', $coverage['min_ratings']), $this->percent($coverage['percentage'])],
            ['Listas de usuario creadas', $lists['user_created']],
            ['Listas editoriales creadas', $lists['editorial_created']],
            ['Listas con al menos un "me gusta"', $lists['liked']],
            ['Personas con «Almas gemelas» activado', $soulmates['enabled']],
            ['Porcentaje de usuarios activos con alguna persona afín', $this->percent($soulmates['active_with_affine'])],
        ]);

        $this->newLine();
        $this->line('Parte social por semana (tramos de 7 días que terminan hoy):');
        $this->table(
            ['Semana', 'Conexiones nuevas', 'Conversaciones con respuesta', 'Enlaces de comparación usados', 'Importaciones terminadas', 'Títulos importados'],
            array_map(fn (array $week) => [
                "{$week['from']} a {$week['until']}",
                $week['connections'],
                $week['answered_conversations'],
                $week['comparisons'],
                $week['imports'],
                $week['imported_titles'],
            ], $summary['weeks'])
        );

        $this->newLine();
        $this->line('Votos por día (por fecha del voto y tipo actual):');

        $rows = [];
        $totals = ['vote' => 0, 'want' => 0, 'not_interested' => 0, 'total' => 0];
        foreach ($summary['votes_per_day'] as $d) {
            $rows[] = [$d['date'], $d['vote'], $d['want'], $d['not_interested'], $d['total']];
            foreach ($totals as $key => $value) {
                $totals[$key] = $value + $d[$key];
            }
        }
        $rows[] = ['Total', $totals['vote'], $totals['want'], $totals['not_interested'], $totals['total']];

        $this->table(['Día', 'vote', 'want', 'not_interested', 'Total'], $rows);

        return self::SUCCESS;
    }

    private function percent(float $value): string
    {
        return number_format($value, 1, ',', '.').' %';
    }
}
