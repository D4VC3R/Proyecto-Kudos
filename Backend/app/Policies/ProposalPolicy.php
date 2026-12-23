<?php

namespace App\Policies;

use App\Models\Proposal;
use App\Models\User;

/**
 * Política de permisos para las propuestas. Crearlas y listar las propias solo pide sesión.
 */
class ProposalPolicy
{
    /** Estados en los que el autor aún puede cambiarla o borrarla. */
    private const OPEN = [Proposal::STATUS_PENDING, Proposal::STATUS_CHANGES_REQUESTED];

    public function view(User $user, Proposal $proposal): bool
    {
        return $user->hasRole('admin') || $proposal->creator_id === $user->id;
    }

    /** El listado de administración. */
    public function reviewAny(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function update(User $user, Proposal $proposal): bool
    {
        return $user->hasRole('admin')
            || ($proposal->creator_id === $user->id && in_array($proposal->status, self::OPEN, true));
    }

    public function delete(User $user, Proposal $proposal): bool
    {
        return in_array($proposal->status, self::OPEN, true) && $this->view($user, $proposal);
    }

    /** Un admin no revisa sus propias propuestas. */
    public function review(User $user, Proposal $proposal): bool
    {
        return $user->hasRole('admin') && $proposal->creator_id !== $user->id;
    }
}
