<?php

namespace App\Notifications;

use App\Models\Task;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Notifica al destinatario de una tarea recién asignada (Fase 6).
 * Canal `database`: aparece en la campana del topbar.
 */
class TaskAssignedNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly Task $task) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => 'Nueva tarea: '.$this->task->title,
            'task_id' => $this->task->id,
            'case_id' => $this->task->case_id,
            'priority' => $this->task->priority?->value,
            'due_at' => optional($this->task->due_at)->toIso8601String(),
            'deep_link' => $this->task->case_id
                ? '/expedientes/'.$this->task->case_id
                : '/tareas',
        ];
    }
}
