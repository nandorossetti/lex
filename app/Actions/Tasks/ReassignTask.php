<?php

namespace App\Actions\Tasks;

use App\Enums\AuditAction;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;
use App\Services\Reminders\ReminderScheduler;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Reasigna una tarea a otro usuario, notifica al nuevo destinatario y
 * resincroniza recordatorios (al cambiar el destinatario los reminders
 * pendientes deben pasar al nuevo asignado).
 */
class ReassignTask
{
    public function __construct(
        private readonly ReminderScheduler $scheduler,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(Task $task, int $newAssigneeId, User $actor): Task
    {
        return DB::transaction(function () use ($task, $newAssigneeId, $actor): Task {
            $oldAssignee = (int) $task->assigned_to;

            if ($oldAssignee === $newAssigneeId) {
                return $task;
            }

            $task->forceFill([
                'assigned_to' => $newAssigneeId,
            ])->save();

            // Limpiamos reminders del anterior y resyncamos para el nuevo.
            $task->reminders()->delete();
            if ($task->due_at !== null) {
                $this->scheduler->syncFor($task);
            }

            $newUser = User::query()->find($newAssigneeId);
            if ($newUser !== null && (int) $newUser->getKey() !== (int) $actor->getKey()) {
                Notification::send($newUser, new TaskAssignedNotification($task));
            }

            $this->audit->record(
                AuditAction::TaskReassigned,
                $task,
                ['assigned_to' => $oldAssignee],
                ['assigned_to' => $newAssigneeId],
                [],
                $actor->getKey(),
            );

            return $task->fresh() ?? $task;
        });
    }
}
