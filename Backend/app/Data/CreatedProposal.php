<?php

namespace App\Data;

use App\Models\Proposal;

/**
 * Resultado de crear una propuesta: la propuesta guardada y si falló el procesado de sus imágenes.
 */
final readonly class CreatedProposal
{
    public function __construct(
        public Proposal $proposal,
        public bool $imagesFailed,
    ) {}
}
