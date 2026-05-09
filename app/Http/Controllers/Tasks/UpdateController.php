<?php

namespace App\Http\Controllers\Tasks;

use App\Actions\Tasks\UpdateTask;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tasks\UpdateTaskRequest;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;

class UpdateController extends Controller
{
    public function __invoke(UpdateTaskRequest $request, Task $task, UpdateTask $update): RedirectResponse
    {
        $update($task, $request->validated());

        $back = $task->case_id
            ? route('cases.show', $task->case_id)
            : route('tasks.index');

        return redirect($back)->with('status', 'Tarea actualizada.');
    }
}
