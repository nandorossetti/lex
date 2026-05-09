<?php

namespace App\Http\Controllers\Tasks;

use App\Actions\Tasks\ReassignTask;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tasks\ReassignTaskRequest;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;

class ReassignController extends Controller
{
    public function __invoke(ReassignTaskRequest $request, Task $task, ReassignTask $reassign): RedirectResponse
    {
        $reassign($task, (int) $request->validated('assigned_to'), $request->user());

        $back = $task->case_id
            ? route('cases.show', $task->case_id)
            : route('tasks.index');

        return redirect($back)->with('status', 'Tarea reasignada.');
    }
}
