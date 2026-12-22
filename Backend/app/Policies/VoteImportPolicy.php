<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VoteImport;
use Illuminate\Auth\Access\Response;

/**
 * Política de permisos para las importaciones de valoraciones: solo su dueño las ve y las gestiona.
 */
class VoteImportPolicy
{
    /** A los demás se les responde 404, para no confirmar que existe. */
    public function manage(User $user, VoteImport $voteImport): Response
    {
        return $user->id === $voteImport->user_id
            ? Response::allow()
            : Response::denyAsNotFound('La importación no existe.');
    }
}
