<?php

namespace App\Http\Controllers\Tasks;

use App\Actions\Tasks\CreateTask;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tasks\StoreTaskRequest;
use Illuminate\Http\RedirectResponse;

class StoreController extends Controller
{
    public function __invoke(StoreTaskRequest $request, CreateTask $create): RedirectResponse
    {
        $task = $create($request->validated(), $request->user());

        $back = $task->case_id
            ? route('cases.show', $task->case_id)
            : route('tasks.index');

        return redirect($back)->with('status', 'Tarea creada.');
    }
}
