<?php

namespace App\Actions\Votes;

use App\Data\VoteResult;
use App\Models\Vote;
use App\Services\Account\KudosService;
use App\Services\Items\ItemStatsService;
use App\Services\Social\UserAffinityService;
use Illuminate\Support\Facades\DB;

/**
 * Cambia la nota de una valoración o el tipo de un voto.
 *
 * Transiciones permitidas:
 * - want / not_interested / skip (heredado) -> vote: guarda la nota, recalcula la media del ítem y otorga los kudos
 *   de primera valoración (idempotentes por usuario e ítem), con un extra si venía de want.
 * - want <-> not_interested (y skip -> cualquiera de los dos): sin nota, sin recalcular y sin kudos.
 * - vote -> vote: cambia la nota y recalcula, sin kudos.
 * vote -> want / not_interested / skip lo rechaza UpdateVoteRequest (hay que borrar el voto y crearlo de nuevo).
 */
class ChangeVoteAction
{
    public function __construct(protected ItemStatsService $itemStatsService, protected KudosService $kudosService, protected UserAffinityService $userAffinityService) {}

    /**
     * @param  array  $payload  Los datos validados: type (tipo destino, opcional) y rating.
     */
    public function execute(Vote $vote, array $payload): VoteResult
    {
        return DB::transaction(function () use ($vote, $payload) {
            $previousType = $vote->type;
            $newType = $payload['type'] ?? $previousType;
            $rewards = [];

            if (! in_array($newType, Vote::RATED_TYPES, true)) {
                // want <-> not_interested (y skip heredado): sin nota, sin medias y sin kudos
                $vote->update(['type' => $newType, 'rating' => null]);
            } else {
                // Sin nota en la petición se conserva la que había
                $vote->update(['type' => $newType, 'rating' => $payload['rating'] ?? $vote->rating]);

                // Antes que los kudos: bloquea el ítem y luego la persona, en el mismo orden que al emitir un voto.
                $this->itemStatsService->recalculate($vote->item_id);

                // Primera valoración desde want/not_interested: kudos idempotentes por (usuario, ítem), como al emitir.
                if (! in_array($previousType, Vote::RATED_TYPES, true)) {
                    $rewards = $this->kudosService->processRating($vote->user, $vote->item_id, fromWishlist: $previousType === Vote::TYPE_WANT);
                    $this->userAffinityService->itemRated($vote->user_id);
                }
            }

            return new VoteResult($vote->fresh(), wasExisting: true, rewards: $rewards);
        });
    }
}
