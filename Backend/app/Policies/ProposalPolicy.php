<?php

namespace App\Policies;

use App\Models\Proposal;
use App\Models\User;

/**
 * Política de permisos para las propuestas. Crearlas y listar las propias solo pide sesión.
 */
class ProposalPolicy
{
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
            || ($proposal->creator_id === $user->id && in_array($proposal->status, Proposal::OPEN_STATUSES, true));
    }

    public function delete(User $user, Proposal $proposal): bool
    {
        return in_array($proposal->status, Proposal::OPEN_STATUSES, true) && $this->view($user, $proposal);
    }

    /** Un admin no revisa sus propias propuestas. */
    public function review(User $user, Proposal $proposal): bool
    {
        return $user->hasRole('admin') && $proposal->creator_id !== $user->id;
    }
}
