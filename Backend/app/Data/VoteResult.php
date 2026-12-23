<?php

namespace App\Data;

use App\Models\Vote;

/**
 * Resultado de emitir o cambiar un voto: el voto, si ya existía y los kudos otorgados.
 */
final readonly class VoteResult
{
    public function __construct(
        public Vote $vote,
        public bool $wasExisting,
        public int $kudosAwarded,
    ) {}
}
