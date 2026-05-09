<?php

namespace App\Http\Controllers\Tasks;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Task;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class IndexController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        $query = Task::query()->with(['assignee', 'case.client'])->orderBy('due_at');

        $isPrivileged = $user !== null && $user->hasAnyRole([
            UserRole::Admin->value,
            UserRole::Direccion->value,
        ]);

        if (! $isPrivileged && $user !== null) {
            $uid = (int) $user->getKey();
            $query->where(function ($q) use ($uid) {
                $q->where('assigned_to', $uid)
                    ->orWhere('created_by', $uid)
                    ->orWhereHas('case', function ($qc) use ($uid) {
                        $qc->where('responsible_user_id', $uid);
                    });
            });
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }
        if ($priority = $request->string('priority')->toString()) {
            $query->where('priority', $priority);
        }
        if ($assigned = $request->string('assigned_to')->toString()) {
            $query->where('assigned_to', (int) $assigned);
        }

        $tasks = $query->paginate(25)->withQueryString();

        return Inertia::render('tasks/index', [
            'tasks' => [
                'data' => collect($tasks->items())->map(function (Task $t) {
                    return [
                        'id' => $t->id,
                        'title' => $t->title,
                        'priority' => $t->priority?->value,
                        'priority_label' => $t->priority?->label(),
                        'status' => $t->status?->value,
                        'status_label' => $t->status?->label(),
                        'due_at' => optional($t->due_at)->toIso8601String(),
                        'completed_at' => optional($t->completed_at)->toIso8601String(),
                        'assignee' => $t->assignee ? [
                            'id' => $t->assignee->id,
                            'name' => $t->assignee->name,
                        ] : null,
                        'case' => $t->case ? [
                            'id' => $t->case->id,
                            'number' => $t->case->number,
                            'title' => $t->case->title,
                        ] : null,
                    ];
                })->all(),
                'meta' => [
                    'current_page' => $tasks->currentPage(),
                    'last_page' => $tasks->lastPage(),
                    'per_page' => $tasks->perPage(),
                    'total' => $tasks->total(),
                ],
            ],
            'filters' => [
                'status' => $request->string('status')->toString() ?: null,
                'priority' => $request->string('priority')->toString() ?: null,
                'assigned_to' => $request->string('assigned_to')->toString() ?: null,
            ],
            'options' => [
                'task_statuses' => array_map(
                    fn (TaskStatus $s) => ['value' => $s->value, 'label' => $s->label()],
                    TaskStatus::cases(),
                ),
                'task_priorities' => array_map(
                    fn (TaskPriority $p) => ['value' => $p->value, 'label' => $p->label()],
                    TaskPriority::cases(),
                ),
            ],
        ]);
    }
}
