<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Event;
use App\Models\LegalCase;
use App\Models\User;

/**
 * Política de Event (Fase 6).
 *
 * - admin recibe TODO via Gate::before.
 * - viewAny: requiere `events.view`.
 * - view: ver caso (CasePolicy) o ser responsable/creador del evento (eventos
 *   sin caso solo son visibles por su responsable, creador, admin/dirección).
 * - create: requiere `events.create`. Si hay caso, debe poder ver el caso.
 * - update: requiere `events.update` y poder ver el evento.
 * - delete: requiere `events.delete` (admin/dirección por defecto) o ser
 *   creador del evento.
 */
class EventPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('events.view');
    }

    public function view(User $user, Event $event): bool
    {
        if (! $user->can('events.view')) {
            return false;
        }

        if ($event->case_id !== null) {
            $case = $event->case ?? LegalCase::query()->find($event->case_id);
            if ($case === null) {
                return false;
            }

            return $user->can('view', $case);
        }

        if ($user->hasAnyRole([UserRole::Admin->value, UserRole::Direccion->value])) {
            return true;
        }

        $userId = (int) $user->getKey();

        return (int) ($event->user_id ?? 0) === $userId
            || (int) ($event->created_by ?? 0) === $userId;
    }

    public function create(User $user, ?LegalCase $case = null): bool
    {
        if (! $user->can('events.create')) {
            return false;
        }

        if ($case !== null) {
            return $user->can('view', $case);
        }

        return true;
    }

    public function update(User $user, Event $event): bool
    {
        if (! $user->can('events.update')) {
            return false;
        }

        return $this->view($user, $event);
    }

    public function delete(User $user, Event $event): bool
    {
        if ($user->hasAnyRole([UserRole::Admin->value, UserRole::Direccion->value])) {
            return true;
        }

        if (! $user->can('events.delete')) {
            // Si no tiene events.delete, solo creador puede borrar (siempre que
            // tenga events.update — es decir, sólo limpieza de su propia agenda).
            if (! $user->can('events.update')) {
                return false;
            }

            return (int) $event->created_by === (int) $user->getKey();
        }

        return $this->view($user, $event);
    }
}
