<?php

namespace App\Actions\Votes;

use App\Models\Vote;
use App\Services\Items\ItemStatsService;
use Illuminate\Support\Facades\DB;

/**
 * Elimina un voto y, si contaba para la media del ítem, la recalcula.
 */
class DeleteVoteAction
{
    public function __construct(protected ItemStatsService $itemStatsService) {}

    public function execute(Vote $vote): void
    {
        DB::transaction(function () use ($vote) {
            $vote->delete();

            if (in_array($vote->type, Vote::RATED_TYPES, true)) {
                $this->itemStatsService->recalculate($vote->item_id);
            }
        });
    }
}
