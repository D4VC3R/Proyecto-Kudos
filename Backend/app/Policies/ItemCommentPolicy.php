<?php

namespace App\Policies;

use App\Models\Item;
use App\Models\ItemComment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Política de permisos para los comentarios de items.
 */
class ItemCommentPolicy
{
    /**
     * Indica si se pueden listar los comentarios de un item: quien puede ver el item.
     *
     * @param  User|null  $user  Usuario autenticado o invitado.
     * @param  Item  $item  Item asociado a los comentarios.
     */
    public function viewAny(?User $user, Item $item): Response|bool
    {
        return (new ItemPolicy)->view($user, $item);
    }

    /**
     * Indica si se puede crear un comentario en un item: hay que poder verlo y que esté activo, también para el admin.
     *
     * @param  User  $user  Usuario autenticado.
     * @param  Item  $item  Item sobre el que se comenta.
     */
    public function create(User $user, Item $item): Response|bool
    {
        $view = (new ItemPolicy)->view($user, $item);

        return $view === true ? $item->status === Item::STATUS_ACTIVE : $view;
    }

    /**
     * Indica si se puede actualizar un comentario.
     *
     * @param  User  $user  Usuario autenticado.
     * @param  ItemComment  $comment  Comentario a modificar.
     */
    public function update(User $user, ItemComment $comment): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        return $user->id === $comment->user_id && ! $comment->is_hidden;
    }

    /**
     * Indica si se puede eliminar un comentario.
     *
     * @param  User  $user  Usuario autenticado.
     * @param  ItemComment  $comment  Comentario a eliminar.
     */
    public function delete(User $user, ItemComment $comment): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Indica si se puede ocultar un comentario.
     *
     * @param  User  $user  Usuario autenticado.
     * @param  ItemComment  $comment  Comentario a ocultar.
     */
    public function hide(User $user, ItemComment $comment): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Indica si se puede mostrar un comentario oculto.
     *
     * @param  User  $user  Usuario autenticado.
     * @param  ItemComment  $comment  Comentario a mostrar.
     */
    public function unhide(User $user, ItemComment $comment): bool
    {
        return $user->hasRole('admin');
    }
}
