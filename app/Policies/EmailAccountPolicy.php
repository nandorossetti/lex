<?php

namespace App\Policies;

use App\Models\EmailAccount;
use App\Models\User;

/**
 * Cada cuenta de email pertenece a UN usuario. Solo el dueño (o admin
 * vía Gate::before) puede operarla. No hay lectura cruzada — el
 * objetivo es que cada usuario gestione su buzón sin que otro lo vea.
 */
class EmailAccountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('email.use');
    }

    public function view(User $user, EmailAccount $account): bool
    {
        return $user->can('email.use') && $account->user_id === $user->getKey();
    }

    public function create(User $user): bool
    {
        return $user->can('email.use');
    }

    public function update(User $user, EmailAccount $account): bool
    {
        return $user->can('email.use') && $account->user_id === $user->getKey();
    }

    public function delete(User $user, EmailAccount $account): bool
    {
        return $user->can('email.use') && $account->user_id === $user->getKey();
    }

    public function sync(User $user, EmailAccount $account): bool
    {
        return $this->view($user, $account);
    }
}
