<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserList;
use App\Services\Social\UserBlockService;
use Illuminate\Auth\Access\Response;

/**
 * Permisos de las listas. El admin gestiona las editoriales (`viewAny`, `create`, `update`) y cada dueño las suyas
 * (`manage`): ninguno de los dos permisos sirve para las listas del otro tipo.
 */
class UserListPolicy
{
    public function __construct(private readonly UserBlockService $userBlockService) {}

    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function update(User $user, UserList $list): bool
    {
        return $user->hasRole('admin') && $list->is_editorial;
    }

    public function manage(User $user, UserList $list): bool
    {
        return ! $list->is_editorial && $user->id === $list->user_id;
    }

    /**
     * Las públicas y no listadas las ve cualquiera, también sin sesión; las privadas, solo su dueño, y ninguna si hay
     * un bloqueo con él. La que no se puede ver responde 404, para no delatar que existe. ListLikeController::index aplica
     * la misma regla en su consulta.
     */
    public function view(?User $user, UserList $list): Response
    {
        $visible = $user?->id === $list->user_id
            || ($list->visibility !== UserList::VISIBILITY_PRIVATE
                && ($list->is_editorial || ! $this->userBlockService->isBlocked($user, $list->user)));

        return $visible ? Response::allow() : Response::denyAsNotFound('La lista no existe.');
    }

    /** "Me gusta": a una lista que se puede ver y que no es propia. */
    public function like(User $user, UserList $list): Response|bool
    {
        $view = $this->view($user, $list);

        return $view->denied() ? $view : $user->id !== $list->user_id;
    }
}
