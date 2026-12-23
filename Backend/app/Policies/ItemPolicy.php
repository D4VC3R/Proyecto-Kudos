<?php

namespace App\Policies;

use App\Models\Item;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Política de permisos para los ítems.
 */
class ItemPolicy
{
    /** El listado de administración: el público no pasa por aquí. */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Un ítem de una categoría inactiva (o sin categoría) no existe para el público, igual que su categoría:
     * da 404 y no 403, para no revelar que existe. El admin lo sigue viendo. Un ítem inactivo sigue dando 403.
     */
    public function view(?User $user, Item $item): Response|bool
    {
        $isAdmin = $user?->hasRole('admin') ?? false;

        if (! $isAdmin && ! ($item->category?->is_active ?? false)) {
            return Response::denyAsNotFound('El ítem no existe.');
        }

        return $isAdmin || $item->status === Item::STATUS_ACTIVE;
    }

    /** Votar y comentar: hay que poder verlo y que esté activo, también para el admin. */
    public function interact(User $user, Item $item): Response|bool
    {
        $view = $this->view($user, $item);

        return $view === true ? $item->status === Item::STATUS_ACTIVE : $view;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function update(User $user, Item $item): bool
    {
        return $user->hasRole('admin');
    }

    public function delete(User $user, Item $item): bool
    {
        return $user->hasRole('admin');
    }
}
