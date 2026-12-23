<?php

namespace App\Actions\Votes;

use App\Data\EmitVoteResult;
use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use App\Services\Account\KudosService;
use App\Services\Items\ItemStatsService;
use App\Services\Social\UserAffinityService;
use Illuminate\Support\Facades\DB;

/**
 * Acción para emitir un voto y otorgar kudos por votos. El bloqueo del ítem serializa los votos simultáneos.
 */
class EmitVoteAction
{
    public function __construct(protected KudosService $kudosService, protected ItemStatsService $itemStatsService, protected UserAffinityService $userAffinityService) {}

    /**
     * Emite un voto para un ítem y otorga kudos si es el primer voto del usuario para ese ítem.
     * Bloquea el ítem al principio de la transacción para evitar el deadlock entre votos simultáneos.
     *
     * @param  User  $user  El usuario que emite el voto
     * @param  array  $voteData  Los datos del voto (debe incluir 'item_id' y opcionalmente 'type' y la nota, en 'rating' o en 'score')
     * @return EmitVoteResult El voto emitido o existente, si ya existía y los kudos otorgados
     *
     * @throws \Throwable
     */
    public function execute(User $user, array $voteData): EmitVoteResult
    {
        return DB::transaction(function () use ($user, $voteData) {
            // Bloquea el ítem antes de leer o insertar el voto. El INSERT en votes toma un KEY SHARE
            // sobre el ítem por la FK y recalculate() pide después FOR UPDATE: si dos votos al mismo ítem
            // llegaban a la vez, cada uno esperaba al otro (deadlock y 500). Con el bloqueo al principio se
            // serializan, y el lockForUpdate() de recalculate() es inocuo dentro de la misma transacción.
            // withTrashed(): solo bloquea la fila; no cambia qué ítems se pueden votar.
            Item::withTrashed()->lockForUpdate()->findOrFail($voteData['item_id']);

            $existingVote = Vote::where('user_id', $user->id)->where('item_id', $voteData['item_id'])->first();
            if ($existingVote) {
                return new EmitVoteResult($existingVote, wasExisting: true, kudosAwarded: 0);
            }

            $voteData['user_id'] = $user->id;
            $voteData['type'] = $voteData['type'] ?? Vote::TYPE_VOTE;

            $vote = Vote::create($voteData);

            $kudosAwarded = 0;

            if ($voteData['type'] === Vote::TYPE_VOTE) {
                $kudosAwarded = $this->kudosService->processFirstTimeVote($user, $voteData['item_id']);

                $this->itemStatsService->recalculate($voteData['item_id']);

                $this->userAffinityService->itemRated($user->id);
            }

            return new EmitVoteResult($vote, wasExisting: false, kudosAwarded: $kudosAwarded);
        });
    }
}
