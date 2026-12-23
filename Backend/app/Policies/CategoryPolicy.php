<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;

/**
 * Política de permisos para las categorías. Las públicas no pasan por aquí: las ve cualquiera.
 */
class CategoryPolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function update(User $user, Category $category): bool
    {
        return $user->hasRole('admin');
    }

    public function delete(User $user, Category $category): bool
    {
        return $user->hasRole('admin');
    }
}
