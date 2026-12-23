<?php

namespace App\Policies;

use App\Models\Item;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Auth\Access\Response;

/**
 * Política de permisos para los votos.
 */
class VotePolicy
{
    /**
     * Indica si se pueden listar los votos.
     *
     * @param  User  $user  Usuario autenticado.
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Indica si se puede ver un voto.
     *
     * @param  User  $user  Usuario autenticado.
     * @param  Vote  $vote  Voto a consultar.
     */
    public function view(User $user, Vote $vote): bool
    {
        return false;
    }

    /**
     * Indica si se puede crear un voto para un item: hay que poder verlo y que esté activo, también para el admin.
     *
     * @param  User  $user  Usuario autenticado.
     * @param  Item  $item  Item sobre el que se vota.
     */
    public function create(User $user, Item $item): Response|bool
    {
        $view = (new ItemPolicy)->view($user, $item);

        return $view === true ? $item->status === Item::STATUS_ACTIVE : $view;
    }

    /**
     * Indica si se puede actualizar un voto.
     *
     * @param  User  $user  Usuario autenticado.
     * @param  Vote  $vote  Voto a modificar.
     */
    public function update(User $user, Vote $vote): bool
    {
        return $user->id === $vote->user_id;
    }

    /**
     * Indica si se puede eliminar un voto.
     *
     * @param  User  $user  Usuario autenticado.
     * @param  Vote  $vote  Voto a eliminar.
     */
    public function delete(User $user, Vote $vote): bool
    {
        return $user->id === $vote->user_id;
    }

    /**
     * Indica si se puede restaurar un voto.
     *
     * @param  User  $user  Usuario autenticado.
     * @param  Vote  $vote  Voto a restaurar.
     */
    public function restore(User $user, Vote $vote): bool
    {
        return false;
    }

    /**
     * Indica si se puede borrar definitivamente un voto.
     *
     * @param  User  $user  Usuario autenticado.
     * @param  Vote  $vote  Voto a borrar definitivamente.
     */
    public function forceDelete(User $user, Vote $vote): bool
    {
        return false;
    }
}
