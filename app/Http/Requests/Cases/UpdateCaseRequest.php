<?php

namespace App\Http\Requests\Cases;

use App\Enums\CasePriority;
use App\Enums\CaseStatus;
use App\Enums\ConfidentialityLevel;
use App\Enums\LegalArea;
use App\Models\LegalCase;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $case = $this->route('case');

        return $case !== null && $this->user()?->can('update', $case) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'legal_area' => ['sometimes', 'required', Rule::in(LegalArea::values())],
            'status' => ['nullable', Rule::in(CaseStatus::values())],
            'priority' => ['nullable', Rule::in(CasePriority::values())],
            'confidentiality_level' => ['nullable', Rule::in(ConfidentialityLevel::values())],
            'responsible_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'opened_at' => ['sometimes', 'required', 'date'],
            'closed_at' => ['nullable', 'date'],
            'legacy_number' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:5000'],

            // Contraseña de acceso para expedientes especialmente protegidos.
            // En `update` es opcional siempre — la regla de "obligatorio si
            // se promueve a especialmente_protegido sin hash previo" se
            // valida en `withValidator()` para tener acceso al estado real
            // del caso en BD.
            'access_password' => [
                'nullable',
                'string',
                'min:8',
                'max:255',
                'confirmed',
            ],
        ];
    }

    /**
     * I-2 / Code-review #1 Fase 3: cualquier cambio del nivel de confidencialidad
     * desde update requiere permiso explícito `cases.viewSensitive`. Sin esto,
     * un rol con `cases.update` (administrativo, abogado responsable) podría
     * degradar/escalar la confidencialidad de un caso a su antojo.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if (! $this->has('confidentiality_level')) {
                return;
            }

            $provided = $this->input('confidentiality_level');
            if ($provided === null || $provided === '') {
                return;
            }

            $case = $this->route('case');
            if (! $case instanceof LegalCase) {
                return;
            }

            $current = $case->confidentiality_level instanceof ConfidentialityLevel
                ? $case->confidentiality_level->value
                : (string) $case->confidentiality_level;

            if ((string) $provided === $current) {
                return; // No-op: mismo valor, sin override.
            }

            // Cualquier cambio del nivel exige permiso explícito.
            if ($this->user() === null || ! $this->user()->can('cases.viewSensitive')) {
                $v->errors()->add(
                    'confidentiality_level',
                    'No tiene permisos para modificar el nivel de confidencialidad de este expediente.',
                );
            }
        });

        // Si se promueve el caso a `especialmente_protegido` y no tiene hash
        // previo, exigir `access_password`. Si ya tenía hash, opcional.
        $validator->after(function (Validator $v) {
            if (! $this->has('confidentiality_level')) {
                return;
            }

            $provided = (string) $this->input('confidentiality_level');
            if ($provided !== ConfidentialityLevel::EspecialmenteProtegido->value) {
                return;
            }

            $case = $this->route('case');
            if (! $case instanceof LegalCase) {
                return;
            }

            // Si ya tenía hash, no exigir nueva password (puede mantenerse).
            if ($case->hasAccessPassword()) {
                return;
            }

            $password = $this->input('access_password');
            if ($password === null || $password === '') {
                $v->errors()->add(
                    'access_password',
                    'Debes establecer una contraseña de acceso para los expedientes especialmente protegidos.',
                );
            }
        });
    }
}
