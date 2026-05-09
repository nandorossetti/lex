<?php

namespace App\Actions\Tasks;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;
use App\Services\Reminders\ReminderScheduler;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Crea una Task, sincroniza reminders (si hay due_at) y notifica al
 * destinatario.
 */
class CreateTask
{
    public function __construct(private readonly ReminderScheduler $scheduler) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function __invoke(array $data, User $creator): Task
    {
        return DB::transaction(function () use ($data, $creator): Task {
            /** @var Task $task */
            $task = Task::query()->create([
                'case_id' => $data['case_id'] ?? null,
                'assigned_to' => (int) $data['assigned_to'],
                'created_by' => $creator->getKey(),
                'title' => (string) $data['title'],
                'description' => $data['description'] ?? null,
                'priority' => $data['priority'] ?? TaskPriority::Normal->value,
                'status' => $data['status'] ?? TaskStatus::Pendiente->value,
                'due_at' => $data['due_at'] ?? null,
                'checklist' => $data['checklist'] ?? null,
            ]);

            if ($task->due_at !== null) {
                $this->scheduler->syncFor($task);
            }

            $assignee = User::query()->find($task->assigned_to);
            if ($assignee !== null && (int) $assignee->getKey() !== (int) $creator->getKey()) {
                Notification::send($assignee, new TaskAssignedNotification($task));
            }

            return $task->fresh(['assignee', 'creator']) ?? $task;
        });
    }
}
