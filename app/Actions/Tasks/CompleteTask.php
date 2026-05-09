<?php

namespace App\Actions\Tasks;

use App\Enums\AuditAction;
use App\Enums\ReminderStatus;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Marca una tarea como completada y elimina reminders pendientes.
 *
 * Genera audit log explícito `task.completed` (separado de `task.updated`
 * que el trait Auditable ya emite por el cambio de status).
 */
class CompleteTask
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(Task $task, User $actor): Task
    {
        return DB::transaction(function () use ($task, $actor): Task {
            $task->forceFill([
                'status' => TaskStatus::Completada->value,
                'completed_at' => now(),
            ])->save();

            $task->reminders()
                ->where('status', ReminderStatus::Pending->value)
                ->delete();

            $this->audit->record(
                AuditAction::TaskCompleted,
                $task,
                [],
                ['status' => TaskStatus::Completada->value],
                [],
                $actor->getKey(),
            );

            return $task->fresh() ?? $task;
        });
    }
}
