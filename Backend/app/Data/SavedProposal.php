<?php

namespace App\Data;

use App\Models\Proposal;

/**
 * Resultado de crear o editar una propuesta: la propuesta guardada y si falló su imagen nueva.
 */
final readonly class SavedProposal
{
    public function __construct(
        public Proposal $proposal,
        public bool $imagesFailed,
    ) {}
}
