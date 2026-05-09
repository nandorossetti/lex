<?php

namespace App\Http\Requests\CaseParties;

use App\Enums\PartyRole;
use App\Models\CaseParty;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCasePartyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $party = $this->route('party');

        return $party !== null && $this->user()?->can('update', $party) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'party_type' => ['sometimes', 'required', Rule::in(PartyRole::values()), $this->uniqueClienteRule()],
            'name' => ['sometimes', 'required', 'string', 'max:200'],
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
     * Code-review I-2 Fase 3: cambiar `party_type` a `cliente` en update debe
     * respetar la unicidad. Sin esto, BD lanza QueryException 500.
     */
    private function uniqueClienteRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value !== PartyRole::Cliente->value) {
                return;
            }

            $case = $this->route('case');
            $caseId = $case?->id ?? $case;
            $party = $this->route('party');
            $partyId = $party?->id ?? $party;

            if ($caseId === null) {
                return;
            }

            $exists = CaseParty::query()
                ->where('case_id', $caseId)
                ->where('party_type', PartyRole::Cliente->value)
                ->when($partyId, fn ($q) => $q->where('id', '!=', $partyId))
                ->exists();

            if ($exists) {
                $fail('Ya existe una parte de tipo "cliente" en este expediente.');
            }
        };
    }

    /**
     * Code-review I-1 Fase 3: `represented_party_id` debe pertenecer al mismo
     * expediente y no a sí misma.
     */
    private function sameCaseRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            $case = $this->route('case');
            $caseId = $case?->id ?? $case;
            $party = $this->route('party');
            $partyId = $party?->id ?? $party;

            if ((int) $value === (int) $partyId) {
                $fail('Una parte no puede representarse a sí misma.');

                return;
            }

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
