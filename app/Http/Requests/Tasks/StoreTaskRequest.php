<?php

namespace App\Http\Requests\Tasks;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\LegalCase;
use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        $case = $this->resolveCase();

        return $this->user()?->can('create', [Task::class, $case]) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'case_id' => ['nullable', 'integer', 'exists:cases,id'],
            'assigned_to' => ['required', 'integer', 'exists:users,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'priority' => ['nullable', Rule::in(TaskPriority::values())],
            'status' => ['nullable', Rule::in(TaskStatus::values())],
            'due_at' => ['nullable', 'date'],
            'checklist' => ['nullable', 'array', 'max:50'],
            'checklist.*.title' => ['required_with:checklist', 'string', 'max:255'],
            'checklist.*.done' => ['sometimes', 'boolean'],
        ];
    }

    private function resolveCase(): ?LegalCase
    {
        $caseId = $this->input('case_id');
        if ($caseId === null) {
            return null;
        }

        return LegalCase::query()->find($caseId);
    }
}
