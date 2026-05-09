<?php

namespace App\Http\Requests\Tasks;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        $task = $this->route('task');
        if (! $task instanceof Task) {
            return false;
        }

        return $this->user()?->can('update', $task) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'priority' => ['sometimes', Rule::in(TaskPriority::values())],
            'status' => ['sometimes', Rule::in(TaskStatus::values())],
            'due_at' => ['sometimes', 'nullable', 'date'],
            'checklist' => ['sometimes', 'nullable', 'array', 'max:50'],
            'checklist.*.title' => ['required_with:checklist', 'string', 'max:255'],
            'checklist.*.done' => ['sometimes', 'boolean'],
        ];
    }
}
