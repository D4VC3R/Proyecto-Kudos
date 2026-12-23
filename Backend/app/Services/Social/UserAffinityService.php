<?php

namespace App\Services\Social;

use App\Jobs\RecalculateUserAffinitiesJob;
use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Personas más afines de cada usuario, guardadas en `user_affinities`. El porcentaje es el de AffinityService::between(),
 * calculado en SQL para comparar a un usuario con todos los demás a la vez.
 *
 * Las filas guardadas no tienen en cuenta los bloqueos: quien las muestre las filtra con UserBlockService::blockedIds(),
 * para que un bloqueo se note al momento.
 */
class UserAffinityService
{
    private const AFFINITY_TYPES = [Vote::TYPE_VOTE, Vote::TYPE_WANT];

    public function __construct(private readonly UserBlockService $blocks) {}

    /**
     * Notas de las personas afines de un usuario, sin las de quien está suspendido o tiene un bloqueo con él.
     */
    public function affineVotes(User $user): Builder
    {
        return DB::table('user_affinities')
            ->join('votes', 'votes.user_id', '=', 'user_affinities.affine_user_id')
            ->where('user_affinities.user_id', $user->id)
            ->whereIn('user_affinities.affine_user_id', User::query()->notCurrentlyBanned()->select('id'))
            ->whereNotIn('user_affinities.affine_user_id', $this->blocks->blockedIds($user))
            ->where('votes.type', Vote::TYPE_VOTE);
    }

    /**
     * Encola el cálculo de un usuario, como mucho una vez por hora. Si ya se hizo en la última hora, lo deja para cuando
     * se cumpla: así no se pierde lo que haya cambiado desde entonces.
     */
    public function queue(string $userId): void
    {
        $key = "affinities:queued:{$userId}";
        $last = Cache::get($key);

        if ($last > now()->timestamp) {
            return;
        }

        $at = $last === null ? now() : Carbon::createFromTimestamp($last)->addHour()->max(now());
        Cache::put($key, $at->timestamp, $at->copy()->addHour());

        RecalculateUserAffinitiesJob::dispatch([$userId])->delay($at)->afterCommit();
    }

    /**
     * Quien llega al mínimo de títulos valorados puede tener ya personas afines: no espera al cálculo de la noche.
     */
    public function itemRated(string $userId): void
    {
        $rated = Vote::query()->where('user_id', $userId)->where('type', Vote::TYPE_VOTE)->count();

        if ($rated === config('affinity.min_common')) {
            $this->queue($userId);
        }
    }

    /**
     * Usuarios cuyos votos no son los de su último cálculo.
     *
     * @return Collection<int, string>
     */
    public function outdatedUserIds(): Collection
    {
        return DB::table('users')
            ->leftJoinSub($this->signatures(), 'current', 'current.user_id', '=', 'users.id')
            ->whereRaw('users.affinity_signature IS DISTINCT FROM current.signature')
            ->orderBy('users.id')
            ->pluck('users.id');
    }

    /**
     * Recalcula las listas de estos usuarios y su sitio en las de los demás. Todo va en una transacción: si algo falla,
     * se queda lo que había.
     *
     * @param  list<string>  $userIds
     */
    public function recalculate(array $userIds): void
    {
        DB::transaction(function () use ($userIds) {
            // Dos cálculos a la vez se pisarían las listas que comparten.
            DB::select("SELECT pg_advisory_xact_lock(hashtext('user_affinities'))");

            // Antes que los votos: si alguien vota mientras tanto, su huella ya no coincide y se repite la noche siguiente.
            $signatures = $this->signatures()->whereIn('user_id', $userIds)->pluck('signature', 'user_id');

            $this->calculatePairs($userIds);
            $this->markListsWithRoom($userIds);
            $this->replacePairs($userIds);

            foreach ($userIds as $userId) {
                DB::table('users')->where('id', $userId)->update(['affinity_signature' => $signatures[$userId] ?? null]);
            }
        });
    }

    /**
     * Huella de los votos que cuentan para la afinidad. Quien está suspendido o no tiene ninguno no sale: su huella es
     * null, y al vencer la suspensión vuelve a entrar en el cálculo.
     */
    private function signatures(): Builder
    {
        return DB::table('votes')
            ->whereIn('type', self::AFFINITY_TYPES)
            ->whereIn('user_id', User::query()->notCurrentlyBanned()->select('id'))
            ->groupBy('user_id')
            ->selectRaw("user_id, md5(string_agg(concat_ws(' ', item_id, type, score), ',' ORDER BY item_id)) AS signature");
    }

    /**
     * Deja en la tabla temporal `affinity_pairs` las parejas de estos usuarios que cumplen los mínimos.
     *
     * Las operaciones van en el mismo orden que en AffinityService para que los decimales sean idénticos, y el redondeo
     * es floor(x + 0.5) porque round() de PostgreSQL lleva los ,5 al par.
     *
     * @param  list<string>  $userIds
     */
    private function calculatePairs(array $userIds): void
    {
        $ratings = Item::query()
            ->visible()
            ->join('votes', 'votes.item_id', '=', 'items.id')
            ->whereIn('votes.type', self::AFFINITY_TYPES)
            ->whereIn('votes.user_id', User::query()->notCurrentlyBanned()->select('id'))
            ->selectRaw('votes.user_id, votes.item_id, votes.type, CAST(votes.score * 10 AS integer) - ?::int AS rating', [config('affinity.center')])
            ->toBase();

        DB::statement('DROP TABLE IF EXISTS affinity_pairs');
        DB::statement('CREATE TEMPORARY TABLE affinity_pairs (user_id uuid, affine_user_id uuid, common integer, percentage smallint) ON COMMIT DROP');

        // MATERIALIZED: cada nota se convierte a entero una vez, y no en cada pareja. Con muchos títulos en común tarda
        // menos de un tercio. La wishlist no lleva nota: no cuenta en COUNT(rating) ni en las sumas.
        DB::insert(<<<SQL
            WITH ratings AS MATERIALIZED ({$ratings->toSql()}),
            sums AS (
                SELECT mine.user_id, theirs.user_id AS affine_user_id,
                    COUNT(mine.rating) AS common,
                    LEAST(?::int, ?::int * (COUNT(*) - COUNT(mine.rating))) AS wishlist_points,
                    SUM(mine.rating * theirs.rating) AS product,
                    SUM(mine.rating * mine.rating) * SUM(theirs.rating * theirs.rating) AS squares
                FROM ratings AS mine
                JOIN ratings AS theirs
                    ON theirs.item_id = mine.item_id AND theirs.type = mine.type AND theirs.user_id <> mine.user_id
                WHERE mine.user_id = ANY(?::uuid[])
                GROUP BY mine.user_id, theirs.user_id
                HAVING COUNT(mine.rating) >= ?
            ),
            percentages AS (
                SELECT user_id, affine_user_id, common, FLOOR(LEAST(100, 50
                    + 50 * COALESCE(product / SQRT(NULLIF(squares, 0)::float8) * common / (common + ?::int), 0)
                    + wishlist_points) + 0.5) AS percentage
                FROM sums
            )
            INSERT INTO affinity_pairs (user_id, affine_user_id, common, percentage)
            SELECT user_id, affine_user_id, common, percentage FROM percentages WHERE percentage > ?
            SQL, [
            ...$ratings->getBindings(),
            config('affinity.wishlist.max_points'),
            config('affinity.wishlist.points'),
            '{'.implode(',', $userIds).'}',
            config('affinity.min_common'),
            config('affinity.shrinkage'),
            config('affinity.stored.above'),
        ]);

        DB::statement('ANALYZE affinity_pairs');
    }

    /**
     * En una lista llena, si alguien de este bloque sale o baja, su sitio puede ser de una persona que no estaba guardada:
     * esa lista queda pendiente para el cálculo siguiente.
     *
     * @param  list<string>  $userIds
     */
    private function markListsWithRoom(array $userIds): void
    {
        $lists = DB::table('user_affinities as list')
            ->leftJoin('affinity_pairs as pair', fn (JoinClause $join) => $join->on('pair.user_id', '=', 'list.affine_user_id')
                ->on('pair.affine_user_id', '=', 'list.user_id'))
            ->whereIn('list.affine_user_id', $userIds)
            ->whereRaw('(pair.user_id IS NULL OR (pair.percentage, pair.common) < (list.percentage, list.common))')
            ->whereIn('list.user_id', DB::table('user_affinities')->select('user_id')->groupBy('user_id')
                ->havingRaw('COUNT(*) >= ?', [config('affinity.stored.limit')]))
            ->select('list.user_id');

        DB::table('users')->whereIn('id', $lists)->update(['affinity_signature' => null]);
    }

    /**
     * Cambia las filas de estos usuarios, en los dos sentidos, por las de `affinity_pairs`, y recorta las listas al límite.
     *
     * @param  list<string>  $userIds
     */
    private function replacePairs(array $userIds): void
    {
        DB::table('user_affinities')->whereIn('user_id', $userIds)->orWhereIn('affine_user_id', $userIds)->delete();

        $saved = DB::table('user_affinities')->whereIn('user_id', DB::table('affinity_pairs')->select('affine_user_id'));

        // UNION quita las repetidas: una pareja del mismo bloque ya está en los dos sentidos. Las guardadas, que son las que
        // tienen fecha, compiten por el puesto con las nuevas para no insertar las que luego habría que recortar.
        $candidates = DB::table('affinity_pairs')->selectRaw('user_id, affine_user_id, percentage, common, NULL::timestamp AS calculated_at')
            ->union(DB::table('affinity_pairs')->selectRaw('affine_user_id, user_id, percentage, common, NULL'))
            ->unionAll($saved);

        DB::table('user_affinities')->insertUsing(
            ['user_id', 'affine_user_id', 'percentage', 'common', 'calculated_at'],
            DB::query()->fromSub($this->ranked($candidates), 'ranked')
                ->whereNull('calculated_at')
                ->where('position', '<=', config('affinity.stored.limit'))
                ->selectRaw('user_id, affine_user_id, percentage, common, ?::timestamp', [now()])
        );

        // En el cálculo completo la tabla cambia casi entera en cada bloque, y con las estadísticas de antes de insertar
        // PostgreSQL llega a tardar minutos en recortarla.
        DB::statement('ANALYZE user_affinities');

        DB::table('user_affinities')
            ->whereIn(DB::raw('(user_id, affine_user_id)'), DB::query()->fromSub($this->ranked($saved), 'ranked')
                ->where('position', '>', config('affinity.stored.limit'))
                ->select('user_id', 'affine_user_id'))
            ->delete();
    }

    /**
     * Añade a cada fila su puesto en la lista del usuario: primero el porcentaje y, si empatan, los títulos en común.
     */
    private function ranked(Builder $pairs): Builder
    {
        return DB::query()->fromSub($pairs, 'pairs')
            ->selectRaw('*, ROW_NUMBER() OVER (PARTITION BY user_id ORDER BY percentage DESC, common DESC, affine_user_id) AS position');
    }
}
