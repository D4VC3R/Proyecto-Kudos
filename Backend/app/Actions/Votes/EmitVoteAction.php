<?php

namespace App\Actions\Votes;

use App\Data\VoteResult;
use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use App\Services\Account\KudosService;
use App\Services\Items\ItemStatsService;
use App\Services\Social\UserAffinityService;
use Illuminate\Support\Facades\DB;

/**
 * Emite un voto y, si es la primera valoración de la persona para ese ítem, otorga kudos.
 */
class EmitVoteAction
{
    public function __construct(protected KudosService $kudosService, protected ItemStatsService $itemStatsService, protected UserAffinityService $userAffinityService) {}

    /**
     * @param  array  $voteData  Los datos validados: item_id, type (opcional) y rating.
     */
    public function execute(User $user, array $voteData): VoteResult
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
                return new VoteResult($existingVote, wasExisting: true, rewards: []);
            }

            $voteData['user_id'] = $user->id;
            $voteData['type'] ??= Vote::TYPE_VOTE;

            $vote = Vote::create($voteData);

            $rewards = [];

            if ($voteData['type'] === Vote::TYPE_VOTE) {
                $rewards = $this->kudosService->processRating($user, $voteData['item_id'], fromWishlist: false);

                $this->itemStatsService->recalculate($voteData['item_id']);

                $this->userAffinityService->itemRated($user->id);
            }

            return new VoteResult($vote, wasExisting: false, rewards: $rewards);
        });
    }
}
