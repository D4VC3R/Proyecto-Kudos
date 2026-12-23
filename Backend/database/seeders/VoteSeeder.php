<?php

namespace Database\Seeders;

use App\Jobs\RecalculateItemStatsJob;
use App\Models\Category;
use App\Models\Item;
use App\Models\KudosTransaction;
use App\Models\User;
use App\Models\Vote;
use App\Services\Items\ItemStatsService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Votos y kudos de prueba (5–20 votos por ítem activo). Solo para desarrollo: fuera de local se niega a
 * ejecutarse, porque en producción los votos son de usuarios reales.
 */
class VoteSeeder extends Seeder
{
    public function run(): void
    {
        // Votos y kudos falsos: nunca fuera de local, ni siquiera con db:seed --class=VoteSeeder --force.
        if (! app()->isLocal()) {
            throw new RuntimeException('VoteSeeder solo se ejecuta en local (APP_ENV=local): genera votos y kudos falsos. Entorno actual: '.app()->environment().'.');
        }

        $itemIds = Item::where('status', Item::STATUS_ACTIVE)->pluck('id');

        if ($itemIds->isEmpty()) {
            $this->command->error('No hay ítems activos. Importa antes el catálogo con catalog:fetch-new.');

            return;
        }

        $userIds = User::pluck('id');

        if ($userIds->isEmpty()) {
            $this->command->error('No hay usuarios disponibles. Ejecuta UserSeeder primero.');

            return;
        }

        $now = now();
        $voteRows = [];
        $kudosRows = [];
        $kudosByUser = [];

        // Recompensa base por voto. El seeder no simula el rendimiento decreciente ni el tope diario.
        $reward = (int) config('kudos.voting.reward');
        $reason = KudosTransaction::REASON_VOTE;

        foreach ($itemIds as $itemId) {
            $numVotes = random_int(5, 20);
            $voters = $userIds->random(min($numVotes, $userIds->count()));

            foreach ($voters as $voterId) {
                $rating = random_int(0, 100);
                $createdAt = Carbon::instance($now)->subDays(random_int(1, 60));

                $voteRows[] = [
                    'id' => Str::uuid()->toString(),
                    'type' => Vote::TYPE_VOTE,
                    'score' => $rating / 10,
                    'rating' => $rating,
                    'user_id' => $voterId,
                    'item_id' => $itemId,
                    'created_at' => $createdAt->toDateTimeString(),
                    'updated_at' => $createdAt->toDateTimeString(),
                ];

                $kudosRows[] = [
                    'id' => Str::uuid()->toString(),
                    'user_id' => $voterId,
                    'kudos_amount' => $reward,
                    'reason' => $reason,
                    // La misma clave que KudosService::buildActionKey().
                    'action_key' => "{$reason}:{$voterId}:{$itemId}",
                    'reference_type' => Item::class,
                    'reference_id' => $itemId,
                    'created_at' => $createdAt->toDateTimeString(),
                    'updated_at' => $createdAt->toDateTimeString(),
                ];

                $kudosByUser[$voterId] = ($kudosByUser[$voterId] ?? 0) + $reward;
            }
        }

        DB::transaction(function () use ($voteRows, $kudosRows, $kudosByUser) {
            foreach (array_chunk($voteRows, 1000) as $chunk) {
                Vote::insert($chunk);
            }

            foreach (array_chunk($kudosRows, 1000) as $chunk) {
                DB::table('kudos_transactions')->insert($chunk);
            }

            foreach ($kudosByUser as $userId => $kudosAmount) {
                User::where('id', $userId)->increment('total_kudos', $kudosAmount);
            }
        });

        Category::query()->pluck('id')->each(fn (string $id) => app(ItemStatsService::class)->refreshCategoryMean($id));
        RecalculateItemStatsJob::dispatchSync($itemIds->all());

        $this->command->info(count($voteRows).' votos generados.');
    }
}
