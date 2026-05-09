<?php

namespace App\Http\Controllers\Tasks;

use App\Actions\Tasks\CompleteTask;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tasks\CompleteTaskRequest;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;

class CompleteController extends Controller
{
    public function __invoke(CompleteTaskRequest $request, Task $task, CompleteTask $complete): RedirectResponse
    {
        $complete($task, $request->user());

        $back = $task->case_id
            ? route('cases.show', $task->case_id)
            : route('tasks.index');

        return redirect($back)->with('status', 'Tarea completada.');
    }
}
