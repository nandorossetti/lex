<?php

namespace App\Http\Requests\Events;

use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Models\Event;
use App\Models\LegalCase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        $case = $this->resolveCase();

        return $this->user()?->can('create', [Event::class, $case]) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'case_id' => ['nullable', 'integer', 'exists:cases,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'type' => ['required', Rule::in(EventType::values())],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'location' => ['nullable', 'string', 'max:255'],
            'meeting_url' => ['nullable', 'url', 'max:500'],
            'status' => ['nullable', Rule::in(EventStatus::values())],
            'reminder_policy' => ['nullable', 'array'],
            'reminder_policy.days_before' => ['nullable', 'array', 'max:20'],
            'reminder_policy.days_before.*' => ['integer', 'min:0', 'max:365'],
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
