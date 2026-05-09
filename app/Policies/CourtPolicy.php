<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Court;
use App\Models\User;

/**
 * Política para el catálogo de juzgados.
 *
 *  - viewAny / view: cualquier usuario autenticado (datos públicos, lectura
 *    para combobox).
 *  - create / update / delete: roles internos con responsabilidad operativa
 *    (admin, dirección, administrativo). admin pasa por Gate::before.
 */
class CourtPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Court $court): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole([
            UserRole::Direccion->value,
            UserRole::Administrativo->value,
        ]);
    }

    public function update(User $user, Court $court): bool
    {
        return $user->hasAnyRole([
            UserRole::Direccion->value,
            UserRole::Administrativo->value,
        ]);
    }

    public function delete(User $user, Court $court): bool
    {
        return $user->hasAnyRole([
            UserRole::Direccion->value,
        ]);
    }
}
