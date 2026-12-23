<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vote;

/**
 * Política de permisos para los votos: solo su autor los cambia. Si puede votar un ítem lo decide ItemPolicy::interact().
 */
class VotePolicy
{
    public function update(User $user, Vote $vote): bool
    {
        return $user->id === $vote->user_id;
    }

    public function delete(User $user, Vote $vote): bool
    {
        return $user->id === $vote->user_id;
    }
}
