<?php

namespace App\Http\Requests\Cases;

use App\Enums\CasePriority;
use App\Enums\CaseStatus;
use App\Enums\ConfidentialityLevel;
use App\Enums\LegalArea;
use App\Models\Client;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('cases.create') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'title' => ['required', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'legal_area' => ['required', Rule::in(LegalArea::values())],
            'status' => ['nullable', Rule::in(CaseStatus::values())],
            'priority' => ['nullable', Rule::in(CasePriority::values())],
            'confidentiality_level' => ['nullable', Rule::in(ConfidentialityLevel::values())],
            'responsible_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'opened_at' => ['required', 'date', 'before_or_equal:today'],
            'legacy_number' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:5000'],

            // Contraseña obligatoria si confidentiality_level = especialmente_protegido.
            // Mínimo 8 caracteres (no es la password del usuario, es del expediente).
            // Se valida `required_if` en lugar de always-required para permitir
            // creaciones con otros niveles de confidencialidad.
            'access_password' => [
                'required_if:confidentiality_level,'.ConfidentialityLevel::EspecialmenteProtegido->value,
                'nullable',
                'string',
                'min:8',
                'max:255',
                'confirmed',
            ],
        ];
    }

    /**
     * Reglas custom no expresables en `rules()`:
     *  - El usuario solo puede establecer una `confidentiality_level` distinta
     *    de la heredada del cliente si tiene `cases.viewSensitive`.
     *    Esto cubre tanto subir el nivel (downgrade malicioso) como bajarlo
     *    cuando el cliente es sensible.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $providedLevel = $this->input('confidentiality_level');

            if ($providedLevel === null || $providedLevel === '') {
                return;
            }

            $clientId = $this->input('client_id');
            if (! $clientId) {
                return;
            }

            /** @var Client|null $client */
            $client = Client::query()->find($clientId);
            if ($client === null) {
                return;
            }

            $clientDefault = $client->default_confidentiality_level;
            if ($clientDefault === null || $clientDefault === '') {
                $clientDefault = ConfidentialityLevel::Normal->value;
            }

            if ((string) $providedLevel === (string) $clientDefault) {
                return; // coincide con el default del cliente: sin override.
            }

            // Override solicitado: requiere permiso `cases.viewSensitive`.
            if ($this->user() === null || ! $this->user()->can('cases.viewSensitive')) {
                $v->errors()->add(
                    'confidentiality_level',
                    'No tiene permisos para asignar un nivel de confidencialidad distinto al predeterminado del cliente.'
                );
            }
        });
    }
}
