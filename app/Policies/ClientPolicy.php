<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\User;

/**
 * Política de autorización para Client (CLAUDE.md sec. 10).
 *
 * Implementación basada en permisos Spatie. Las restricciones contextuales
 * (cliente vinculado a expediente con confidencialidad alta) se añadirán en
 * fases posteriores. La regla `Gate::before` del AppServiceProvider concede
 * todo a admin sin tocar este policy.
 */
class ClientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('clients.viewAny');
    }

    public function view(User $user, Client $client): bool
    {
        return $user->can('clients.view');
    }

    public function create(User $user): bool
    {
        return $user->can('clients.create');
    }

    public function update(User $user, Client $client): bool
    {
        return $user->can('clients.update');
    }

    public function delete(User $user, Client $client): bool
    {
        return $user->can('clients.delete');
    }
}
