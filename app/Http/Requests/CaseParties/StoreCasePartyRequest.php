<?php

namespace App\Http\Requests\CaseParties;

use App\Enums\PartyRole;
use App\Models\CaseParty;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCasePartyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $case = $this->route('case');

        return $case !== null && $this->user()?->can('create', [CaseParty::class, $case]) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'party_type' => ['required', Rule::in(PartyRole::values()), $this->uniqueClienteRule()],
            'name' => ['required', 'string', 'max:200'],
            'client_id' => ['nullable', 'integer', 'exists:clients,id'],
            'contact_id' => ['nullable', 'integer', 'exists:client_contacts,id'],
            'represented_party_id' => ['nullable', 'integer', $this->sameCaseRule()],
            'document_type' => ['nullable', 'string', 'max:20'],
            'document_number' => ['nullable', 'string', 'max:40'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * Solo una parte con `party_type='cliente'` por expediente.
     */
    private function uniqueClienteRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value !== PartyRole::Cliente->value) {
                return;
            }

            $case = $this->route('case');
            $caseId = $case?->id ?? $case;

            if ($caseId === null) {
                return;
            }

            $exists = CaseParty::query()
                ->where('case_id', $caseId)
                ->where('party_type', PartyRole::Cliente->value)
                ->exists();

            if ($exists) {
                $fail('Ya existe una parte de tipo "cliente" en este expediente.');
            }
        };
    }

    /**
     * Code-review I-1 Fase 3: `represented_party_id` debe pertenecer al mismo
     * expediente. Permitirlo cross-case filtra relaciones entre clientes y
     * abre vías de inferencia de cartera.
     */
    protected function sameCaseRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            $case = $this->route('case');
            $caseId = $case?->id ?? $case;

            $belongs = CaseParty::query()
                ->where('id', $value)
                ->where('case_id', $caseId)
                ->exists();

            if (! $belongs) {
                $fail('La parte representada debe pertenecer al mismo expediente.');
            }
        };
    }
}
