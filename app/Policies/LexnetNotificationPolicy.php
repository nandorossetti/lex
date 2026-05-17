<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\LexnetNotification;
use App\Models\User;

/**
 * Política para `LexnetNotification`. La bandeja LexNET es interna del
 * despacho — los permisos viven en spatie/permission con prefijo
 * `lexnet.*`. La restricción contextual se aplica al vincular: un
 * abogado/colaborador solo puede vincular a expedientes que ya tiene
 * permiso de ver (delega en `CasePolicy::update`).
 *
 * admin recibe TODO via Gate::before en AppServiceProvider.
 */
class LexnetNotificationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('lexnet.view');
    }

    public function view(User $user, LexnetNotification $notification): bool
    {
        return $user->can('lexnet.view');
    }

    public function create(User $user): bool
    {
        return $user->can('lexnet.upload');
    }

    public function acknowledge(User $user, LexnetNotification $notification): bool
    {
        return $user->can('lexnet.acknowledge');
    }

    public function link(User $user, LexnetNotification $notification): bool
    {
        return $user->can('lexnet.link');
    }

    public function archive(User $user, LexnetNotification $notification): bool
    {
        return $user->can('lexnet.acknowledge');
    }

    public function downloadFile(User $user, LexnetNotification $notification): bool
    {
        return $user->can('lexnet.view');
    }

    public function delete(User $user, LexnetNotification $notification): bool
    {
        if (! $user->can('lexnet.delete')) {
            return false;
        }

        return $user->hasAnyRole([
            UserRole::Admin->value,
            UserRole::Direccion->value,
        ]);
    }
}
