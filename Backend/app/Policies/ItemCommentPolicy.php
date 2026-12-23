<?php

namespace App\Policies;

use App\Models\ItemComment;
use App\Models\User;

/**
 * Política de permisos para los comentarios. Leerlos y escribirlos depende del ítem: ItemPolicy::view() e interact().
 */
class ItemCommentPolicy
{
    public function update(User $user, ItemComment $comment): bool
    {
        return $user->hasRole('admin') || ($user->id === $comment->user_id && ! $comment->is_hidden);
    }

    public function delete(User $user, ItemComment $comment): bool
    {
        return $user->hasRole('admin');
    }

    public function hide(User $user, ItemComment $comment): bool
    {
        return $user->hasRole('admin');
    }

    public function unhide(User $user, ItemComment $comment): bool
    {
        return $user->hasRole('admin');
    }
}
