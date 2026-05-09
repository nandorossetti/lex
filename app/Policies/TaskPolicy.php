<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\LegalCase;
use App\Models\Task;
use App\Models\User;

/**
 * Política de Task (Fase 6).
 *
 *  - admin: todo (Gate::before).
 *  - viewAny: requiere `tasks.view`.
 *  - view: si la tarea tiene caso, requiere ver el caso; si no, requiere
 *    ser assignee, creator, admin o dirección.
 *  - create: requiere `tasks.create`. Si hay caso, además poder ver el caso.
 *  - update (status / atributos): assignee O admin/dirección con `tasks.update`.
 *    Otros roles con tasks.update: pueden actualizar tareas que ELLOS crearon.
 *  - reassign: admin/dirección o abogado responsable del caso (cuando case_id).
 *    Para tareas sin caso, requiere `tasks.assign`.
 *  - delete: admin/dirección.
 */
class TaskPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('tasks.view');
    }

    public function view(User $user, Task $task): bool
    {
        if (! $user->can('tasks.view')) {
            return false;
        }

        if ($task->case_id !== null) {
            $case = $task->case ?? LegalCase::query()->find($task->case_id);
            if ($case === null) {
                return false;
            }

            return $user->can('view', $case);
        }

        if ($user->hasAnyRole([UserRole::Admin->value, UserRole::Direccion->value])) {
            return true;
        }

        $uid = (int) $user->getKey();

        return (int) $task->assigned_to === $uid
            || (int) $task->created_by === $uid;
    }

    public function create(User $user, ?LegalCase $case = null): bool
    {
        if (! $user->can('tasks.create')) {
            return false;
        }

        if ($case !== null) {
            return $user->can('view', $case);
        }

        return true;
    }

    public function update(User $user, Task $task): bool
    {
        if (! $user->can('tasks.update')) {
            return false;
        }

        if ($user->hasAnyRole([UserRole::Admin->value, UserRole::Direccion->value])) {
            return true;
        }

        $uid = (int) $user->getKey();
        if ((int) $task->assigned_to === $uid) {
            return true;
        }

        if ((int) $task->created_by === $uid) {
            return true;
        }

        return false;
    }

    public function complete(User $user, Task $task): bool
    {
        return $this->update($user, $task);
    }

    public function reassign(User $user, Task $task): bool
    {
        if ($user->hasAnyRole([UserRole::Admin->value, UserRole::Direccion->value])) {
            return true;
        }

        // Abogado responsable del caso: puede reasignar dentro del expediente
        // aunque su rol no tenga `tasks.assign` (matriz contextual).
        if ($task->case_id !== null && $user->hasRole(UserRole::Abogado->value)) {
            $case = $task->case ?? LegalCase::query()->find($task->case_id);
            if ($case !== null && (int) $case->responsible_user_id === (int) $user->getKey()) {
                return true;
            }
        }

        // Otros roles requieren permiso explícito `tasks.assign`.
        if (! $user->can('tasks.assign')) {
            return false;
        }

        if ($task->case_id !== null) {
            $case = $task->case ?? LegalCase::query()->find($task->case_id);
            if ($case === null) {
                return false;
            }

            return (int) $case->responsible_user_id === (int) $user->getKey();
        }

        return true;
    }

    public function delete(User $user, Task $task): bool
    {
        return $user->hasAnyRole([UserRole::Admin->value, UserRole::Direccion->value]);
    }
}
