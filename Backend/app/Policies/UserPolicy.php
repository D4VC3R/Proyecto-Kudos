<?php

namespace App\Policies;

use App\Models\User;

/**
 * Que un administrador no pueda suspenderse ni cerrarse las sesiones no está aquí: es un error de validación (422).
 */
class UserPolicy
{
    /** Consultar y moderar a los usuarios desde el panel. */
    public function manage(User $user): bool
    {
        return $user->hasRole('admin');
    }

    /** La administración no bloquea a nadie: tiene que poder moderar. */
    public function block(User $user): bool
    {
        return ! $user->hasRole('admin');
    }

    /**
     * Cada uno borra solo su cuenta. Las de administrador no se borran desde el perfil: sus listas editoriales
     * desaparecerían de la portada.
     */
    public function deleteOwnAccount(User $user, User $model): bool
    {
        return $user->is($model) && ! $user->hasRole('admin');
    }
}
