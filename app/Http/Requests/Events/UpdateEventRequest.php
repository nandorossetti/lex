<?php

namespace App\Http\Requests\Events;

use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        $event = $this->route('event');
        if (! $event instanceof Event) {
            return false;
        }

        return $this->user()?->can('update', $event) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'case_id' => ['sometimes', 'nullable', 'integer', 'exists:cases,id'],
            'user_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'type' => ['sometimes', Rule::in(EventType::values())],
            'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'starts_at' => ['sometimes', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:starts_at'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'meeting_url' => ['sometimes', 'nullable', 'url', 'max:500'],
            'status' => ['sometimes', Rule::in(EventStatus::values())],
            'reminder_policy' => ['sometimes', 'nullable', 'array'],
            'reminder_policy.days_before' => ['nullable', 'array', 'max:20'],
            'reminder_policy.days_before.*' => ['integer', 'min:0', 'max:365'],
        ];
    }
}
