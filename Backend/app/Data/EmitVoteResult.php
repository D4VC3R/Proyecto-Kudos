<?php

namespace App\Data;

use App\Models\Vote;

/**
 * Resultado de emitir un voto: el voto (nuevo o ya existente), si ya existía y los kudos otorgados.
 */
final readonly class EmitVoteResult
{
    public function __construct(
        public Vote $vote,
        public bool $wasExisting,
        public int $kudosAwarded,
    ) {}
}
