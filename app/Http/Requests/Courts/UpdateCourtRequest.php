<?php

namespace App\Http\Requests\Courts;

use App\Enums\Jurisdiction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCourtRequest extends FormRequest
{
    public function authorize(): bool
    {
        $court = $this->route('court');

        return $court !== null && $this->user()?->can('update', $court) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:200'],
            'type' => ['sometimes', 'required', 'string', 'max:60'],
            'jurisdiction' => ['sometimes', 'required', Rule::in(Jurisdiction::values())],
            'city' => ['sometimes', 'required', 'string', 'max:120'],
            'judicial_district' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
