<?php

namespace App\Actions\Tasks;

use App\Models\Task;
use App\Services\Reminders\ReminderScheduler;
use Illuminate\Support\Facades\DB;

/**
 * Actualiza una Task; resincroniza reminders si cambió la fecha o la policy.
 */
class UpdateTask
{
    public function __construct(private readonly ReminderScheduler $scheduler) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function __invoke(Task $task, array $data): Task
    {
        return DB::transaction(function () use ($task, $data): Task {
            $attributes = array_intersect_key(
                $data,
                array_flip([
                    'case_id',
                    'title',
                    'description',
                    'priority',
                    'status',
                    'due_at',
                    'checklist',
                ]),
            );

            if ($attributes !== []) {
                $task->fill($attributes);
                $task->save();
            }

            if ($task->due_at !== null) {
                $this->scheduler->syncFor($task);
            }

            return $task->fresh(['assignee', 'creator']) ?? $task;
        });
    }
}
