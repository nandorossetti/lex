<?php

namespace App\Http\Requests\Proceedings;

use App\Enums\Jurisdiction;
use App\Enums\ProceedingPhase;
use App\Models\Proceeding;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProceedingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $proceeding = $this->route('proceeding');

        return $proceeding !== null && $this->user()?->can('update', $proceeding) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'court_id' => ['sometimes', 'required', 'integer', 'exists:courts,id'],
            'jurisdiction' => ['nullable', Rule::in(Jurisdiction::values())],
            'procedure_type' => ['nullable', 'string', 'max:120'],
            'procedure_number' => ['nullable', 'string', 'max:60'],
            'diligences_number' => ['nullable', 'string', 'max:60'],
            'autos_number' => ['nullable', 'string', 'max:60'],
            'phase' => ['nullable', Rule::in(ProceedingPhase::values())],
            'status' => ['nullable', 'string', 'max:40'],
            'admission_date' => ['nullable', 'date'],
            'trial_date' => ['nullable', 'date'],
            'judgment_date' => ['nullable', 'date'],
            'judgment_result' => ['nullable', 'string'],
            'appeal_deadline' => ['nullable', 'date'],
            'apud_acta_required' => ['nullable', 'boolean'],
            'apud_acta_status' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * Code-review I-3 Fase 3: la coherencia de fechas debe evaluarse contra el
     * estado COMBINADO (BD + payload), no solo contra el payload. Si el cliente
     * envía solo `judgment_date`, se debe validar contra `trial_date` ya
     * persistida. Las reglas declarativas `after_or_equal:trial_date` no lo
     * cubren porque comparan contra el request, donde `trial_date` está vacío.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $proceeding = $this->route('proceeding');
            if (! $proceeding instanceof Proceeding) {
                return;
            }

            $admission = $this->resolveDate('admission_date', $proceeding->admission_date?->toDateString());
            $trial = $this->resolveDate('trial_date', $proceeding->trial_date?->toDateString());
            $judgment = $this->resolveDate('judgment_date', $proceeding->judgment_date?->toDateString());

            if ($admission !== null && $trial !== null && $trial < $admission) {
                $v->errors()->add(
                    'trial_date',
                    'La fecha de juicio no puede ser anterior a la fecha de admisión.',
                );
            }

            if ($trial !== null && $judgment !== null && $judgment < $trial) {
                $v->errors()->add(
                    'judgment_date',
                    'La fecha de sentencia no puede ser anterior a la fecha de juicio.',
                );
            }
        });
    }

    private function resolveDate(string $key, ?string $fallback): ?string
    {
        if (! $this->has($key)) {
            return $fallback;
        }
        $value = $this->input($key);

        return $value === null || $value === '' ? null : (string) $value;
    }
}
