<?php

namespace App\Services\Site;

use App\Models\Item;
use App\Models\Profile;
use App\Models\UserList;
use App\Models\Vote;
use App\Models\VoteImport;
use App\Models\VoteImportRow;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Métricas de uso de Kudos (producto/vision.md §4) para el comando `kudos:metrics`.
 * Solo lecturas sobre la base de datos; sin analítica externa.
 */
class UsageMetricsService
{
    /**
     * Periodo de N días naturales que termina ahora: desde las 00:00 de hace N-1 días hasta $now.
     * Con N = 7, hoy y los 6 días anteriores.
     */
    public function periodStart(int $days, CarbonInterface $now): CarbonImmutable
    {
        return CarbonImmutable::instance($now)->subDays($days - 1)->startOfDay();
    }

    /**
     * Todas las métricas del periodo.
     *
     * @return array{from: CarbonImmutable, until: CarbonImmutable, days: int, active_users: int,
     *     votes_per_day: list<array{date: string, vote: int, want: int, not_interested: int, total: int}>,
     *     rating_coverage: array{items: int, rated_items: int, min_ratings: int, percentage: float},
     *     lists: array{user_created: int, editorial_created: int, liked: int},
     *     soulmates: array{enabled: int, active_with_affine: float},
     *     weeks: list<array{from: string, until: string, connections: int, answered_conversations: int, comparisons: int,
     *     imports: int, imported_titles: int}>}
     */
    public function summary(int $days, ?CarbonInterface $now = null): array
    {
        $until = CarbonImmutable::instance($now ?? now());
        $from = $this->periodStart($days, $until);

        return [
            'from' => $from,
            'until' => $until,
            'days' => $days,
            'active_users' => $this->activeUsers($from, $until),
            'votes_per_day' => $this->votesPerDay($from, $until),
            'rating_coverage' => $this->ratingCoverage(),
            'lists' => $this->listCounts($from, $until),
            'soulmates' => $this->soulmates($from, $until),
            'weeks' => $this->socialPerWeek($from, $until),
        ];
    }

    /**
     * Usuarios distintos con al menos un voto o un comentario en el periodo.
     */
    public function activeUsers(CarbonInterface $from, CarbonInterface $until): int
    {
        return $this->activeUserIds($from, $until)->count();
    }

    /**
     * Los votos usan updated_at porque una transición (want -> valoración, cambio de nota) actualiza la fila
     * y también es actividad (al crear, updated_at = created_at). Importar no lo es: un voto importado solo cuenta si se
     * cambia después. Los comentarios usan created_at (ocultar un comentario cambia updated_at pero no es actividad del
     * usuario) y se cuentan aunque luego se hayan borrado u ocultado (DB::table, sin el scope de borrado suave), salvo
     * los de cuentas borradas, que ya no son de nadie. El union ya elimina duplicados.
     */
    private function activeUserIds(CarbonInterface $from, CarbonInterface $until): Builder
    {
        // El segundo de margen: al importar, imported_at se fija justo antes que updated_at y puede caer en el anterior.
        $voters = DB::table('votes')->select('user_id')
            ->whereBetween('updated_at', [$from, $until])
            ->whereRaw("(imported_at IS NULL OR updated_at > imported_at + INTERVAL '1 second')");
        $commenters = DB::table('item_comments')->select('user_id')
            ->whereBetween('created_at', [$from, $until])
            ->whereNotNull('user_id');

        return DB::query()->fromSub($voters->union($commenters), 'active_users');
    }

    /**
     * Una fila por día natural del periodo, en orden ascendente, incluidos los días sin votos (a 0).
     * Se agrupa por created_at (fecha del primer voto sobre ese ítem) y el tipo es el actual de la fila;
     * los votos borrados no cuentan (no hay histórico), ni los importados.
     *
     * @return list<array{date: string, vote: int, want: int, not_interested: int, total: int}>
     */
    public function votesPerDay(CarbonInterface $from, CarbonInterface $until): array
    {
        $counts = DB::table('votes')
            ->selectRaw('DATE(created_at) AS day, type, COUNT(*) AS total')
            ->whereBetween('created_at', [$from, $until])
            ->whereNull('imported_at')
            ->groupByRaw('DATE(created_at), type')
            ->get();

        $days = [];
        $period = CarbonPeriod::create(
            CarbonImmutable::instance($from)->startOfDay(),
            '1 day',
            CarbonImmutable::instance($until)->startOfDay()
        );
        foreach ($period as $day) {
            $key = $day->format('Y-m-d');
            $days[$key] = ['date' => $key, 'vote' => 0, 'want' => 0, 'not_interested' => 0, 'total' => 0];
        }

        foreach ($counts as $row) {
            $key = substr((string) $row->day, 0, 10);
            if (! isset($days[$key])) {
                continue;
            }

            if ($row->type === Vote::TYPE_VOTE) {
                $column = 'vote';
            } elseif ($row->type === Vote::TYPE_WANT) {
                $column = 'want';
            } elseif (in_array($row->type, Vote::NOT_INTERESTED_TYPES, true)) {
                $column = 'not_interested';
            } else {
                continue;
            }

            $days[$key][$column] += (int) $row->total;
            $days[$key]['total'] += (int) $row->total;
        }

        return array_values($days);
    }

    /**
     * Ítems visibles (activos, sin borrar y de categoría activa) y cuántos tienen al menos
     * kudos.metrics.min_ratings votos de Vote::RATED_TYPES. Foto actual, no depende del periodo.
     * Se cuenta desde votes y no desde items.vote_count (caché que se recalcula de noche).
     *
     * @return array{items: int, rated_items: int, min_ratings: int, percentage: float}
     */
    public function ratingCoverage(): array
    {
        $minRatings = (int) config('kudos.metrics.min_ratings', 5);
        $items = Item::query()->visible();

        $total = (clone $items)->count();
        $rated = (clone $items)->whereIn('id', Vote::query()
            ->select('item_id')
            ->whereIn('type', Vote::RATED_TYPES)
            ->groupBy('item_id')
            ->havingRaw('COUNT(*) >= ?', [$minRatings]))
            ->count();

        return [
            'items' => $total,
            'rated_items' => $rated,
            'min_ratings' => $minRatings,
            'percentage' => $this->percentage($rated, $total),
        ];
    }

    /**
     * "Creadas" cuenta también las borradas después (mide la actividad del periodo); "con al menos un me gusta"
     * es una foto actual de las listas no borradas y usa likes_count, que se mantiene con los "me gusta".
     *
     * @return array{user_created: int, editorial_created: int, liked: int}
     */
    public function listCounts(CarbonInterface $from, CarbonInterface $until): array
    {
        return [
            'user_created' => UserList::withTrashed()->where('is_editorial', false)->whereBetween('created_at', [$from, $until])->count(),
            'editorial_created' => UserList::withTrashed()->where('is_editorial', true)->whereBetween('created_at', [$from, $until])->count(),
            'liked' => UserList::query()->where('likes_count', '>', 0)->count(),
        ];
    }

    /**
     * Personas con «Almas gemelas» activado (foto actual) y porcentaje de los usuarios activos del periodo que tienen
     * guardada al menos una persona afín, la vean o no.
     *
     * @return array{enabled: int, active_with_affine: float}
     */
    public function soulmates(CarbonInterface $from, CarbonInterface $until): array
    {
        $active = $this->activeUserIds($from, $until);
        $withAffine = (clone $active)->whereIn('user_id', DB::table('user_affinities')->select('user_id'))->count();

        return [
            'enabled' => Profile::query()->where('soulmates_enabled', true)->count(),
            'active_with_affine' => $this->percentage($withAffine, $active->count()),
        ];
    }

    /**
     * Una fila por semana del periodo, en orden ascendente. Son tramos de 7 días que terminan hoy, no semanas naturales:
     * así la última siempre está completa y, si los días no son múltiplo de 7, la corta es la primera.
     *
     * Las conexiones rotas y lo de las cuentas borradas desaparece de la base de datos y deja de contar, salvo la
     * conversación que conserva la otra persona y el recuento de comparaciones, que es anónimo.
     *
     * @return list<array{from: string, until: string, connections: int, answered_conversations: int, comparisons: int,
     *     imports: int, imported_titles: int}>
     */
    public function socialPerWeek(CarbonInterface $from, CarbonInterface $until): array
    {
        $from = CarbonImmutable::instance($from);
        $weeks = [];

        for ($end = CarbonImmutable::instance($until); $end >= $from; $end = $start->subSecond()) {
            $start = $end->startOfDay()->subDays(6)->max($from);
            $imports = DB::table('vote_imports')
                ->where('status', VoteImport::STATUS_COMPLETED)
                ->whereBetween('finished_at', [$start, $end])
                ->selectRaw('COUNT(*) AS total, SUM((summary ->> ?)::int) AS titles', [VoteImportRow::STATUS_IMPORTED])
                ->first();

            $weeks[] = [
                'from' => $start->toDateString(),
                'until' => $end->toDateString(),
                'connections' => DB::table('connections')->whereBetween('created_at', [$start, $end])->count(),
                'answered_conversations' => $this->answeredConversations($start, $end),
                'comparisons' => (int) DB::table('comparison_uses')
                    ->whereBetween('day', [$start->toDateString(), $end->toDateString()])
                    ->sum('uses'),
                'imports' => $imports->total,
                'imported_titles' => (int) $imports->titles,
            ];
        }

        return array_reverse($weeks);
    }

    /**
     * Conversaciones en las que la segunda persona escribió por primera vez en esas fechas: cada una cuenta una sola vez.
     */
    private function answeredConversations(CarbonInterface $from, CarbonInterface $until): int
    {
        // Los mensajes de quien borró su cuenta tienen sender_id null, y GROUP BY los junta como los de una persona más.
        $firstMessages = DB::table('messages')
            ->selectRaw('conversation_id, MIN(created_at) AS sent_at')
            ->groupBy('conversation_id', 'sender_id');

        $answers = DB::query()->fromSub($firstMessages, 'first_messages')
            ->selectRaw('MAX(sent_at) AS answered_at')
            ->groupBy('conversation_id')
            ->havingRaw('COUNT(*) = 2');

        return DB::query()->fromSub($answers, 'answers')->whereBetween('answered_at', [$from, $until])->count();
    }

    private function percentage(int $part, int $total): float
    {
        return $total > 0 ? round($part * 100 / $total, 1) : 0.0;
    }
}
