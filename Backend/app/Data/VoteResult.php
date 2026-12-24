<?php

namespace App\Data;

use App\Models\Vote;

/**
 * Resultado de emitir o cambiar un voto: el voto, si ya existía y las recompensas dadas.
 */
final readonly class VoteResult
{
    /**
     * @param  list<array{reason: string, label: string, kudos_amount: int}>  $rewards
     */
    public function __construct(
        public Vote $vote,
        public bool $wasExisting,
        public array $rewards,
    ) {}
}
