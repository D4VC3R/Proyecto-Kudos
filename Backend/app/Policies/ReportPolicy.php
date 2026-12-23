<?php

namespace App\Policies;

use App\Models\User;

class ReportPolicy
{
    /** Consultar y resolver la cola de reportes. */
    public function manage(User $user): bool
    {
        return $user->hasRole('admin');
    }
}
