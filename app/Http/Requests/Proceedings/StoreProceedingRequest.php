<?php

namespace App\Http\Requests\Proceedings;

use App\Enums\Jurisdiction;
use App\Enums\ProceedingPhase;
use App\Models\Proceeding;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProceedingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $case = $this->route('case');

        return $case !== null && $this->user()?->can('create', [Proceeding::class, $case]) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'court_id' => ['required', 'integer', 'exists:courts,id'],
            'jurisdiction' => ['nullable', Rule::in(Jurisdiction::values())],
            'procedure_type' => ['nullable', 'string', 'max:120'],
            'procedure_number' => ['nullable', 'string', 'max:60'],
            'diligences_number' => ['nullable', 'string', 'max:60'],
            'autos_number' => ['nullable', 'string', 'max:60'],
            'phase' => ['nullable', Rule::in(ProceedingPhase::values())],
            'status' => ['nullable', 'string', 'max:40'],
            'admission_date' => ['nullable', 'date'],
            'trial_date' => ['nullable', 'date', 'after_or_equal:admission_date'],
            'judgment_date' => ['nullable', 'date', 'after_or_equal:trial_date'],
            'judgment_result' => ['nullable', 'string'],
            'appeal_deadline' => ['nullable', 'date'],
            'apud_acta_required' => ['nullable', 'boolean'],
            'apud_acta_status' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'trial_date.after_or_equal' => 'La fecha de juicio debe ser igual o posterior a la fecha de admisión.',
            'judgment_date.after_or_equal' => 'La fecha de sentencia debe ser igual o posterior a la fecha de juicio.',
        ];
    }
}
