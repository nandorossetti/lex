<?php

namespace App\Http\Requests\Clients;

use App\Enums\ClientDocumentType;
use App\Enums\ClientType;
use App\Enums\ContactChannel;
use App\Models\Client;
use App\Rules\ValidSpanishDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        $client = $this->route('client');

        if (! $client instanceof Client) {
            return false;
        }

        return $this->user()?->can('update', $client) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Client|null $client */
        $client = $this->route('client');
        $clientId = $client?->getKey();

        $type = $this->input('type');

        $individual = in_array($type, [
            ClientType::PersonaFisica->value,
            ClientType::Autonomo->value,
        ], true);

        $legalEntity = in_array($type, [
            ClientType::PersonaJuridica->value,
            ClientType::ComunidadPropietarios->value,
            ClientType::Administracion->value,
        ], true);

        return [
            'type' => ['required', Rule::in(ClientType::values())],

            'name' => [$individual ? 'required' : 'nullable', 'string', 'max:120'],
            'surname' => [$individual ? 'required' : 'nullable', 'string', 'max:120'],
            'business_name' => [$legalEntity ? 'required' : 'nullable', 'string', 'max:200'],

            'document_type' => ['nullable', Rule::in(ClientDocumentType::values())],
            'document_number' => [
                'nullable',
                'string',
                'max:40',
                new ValidSpanishDocument($this->input('document_type')),
                Rule::unique('clients', 'document_number')
                    ->ignore($clientId)
                    ->where(fn ($q) => $q->where('document_type', $this->input('document_type'))
                        ->whereNull('deleted_at')),
            ],

            'birth_date' => ['nullable', 'date', 'before_or_equal:today'],
            'nationality' => ['nullable', 'string', 'max:60'],
            'marital_status' => ['nullable', 'string', 'max:40'],
            'profession' => ['nullable', 'string', 'max:120'],

            'fiscal_address' => ['nullable', 'array'],
            'notification_address' => ['nullable', 'array'],

            'preferred_contact_channel' => ['nullable', Rule::in(ContactChannel::values())],
            'data_protection_notice_delivered_at' => ['nullable', 'date'],

            'notes' => ['nullable', 'string', 'max:5000'],

            'email' => ['nullable', 'email', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'document_number.unique' => 'Ya existe un cliente activo con este número de documento.',
            'name.required' => 'El nombre es obligatorio para personas físicas.',
            'surname.required' => 'Los apellidos son obligatorios para personas físicas.',
            'business_name.required' => 'La razón social es obligatoria para personas jurídicas.',
            'type.required' => 'El tipo de cliente es obligatorio.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $documentNumber = $this->input('document_number');
        if (is_string($documentNumber) && trim($documentNumber) !== '') {
            $this->merge([
                'document_number' => strtoupper(trim($documentNumber)),
            ]);
        }

        $documentType = $this->input('document_type');
        if (is_string($documentType) && $documentType !== '') {
            $this->merge([
                'document_type' => strtolower(trim($documentType)),
            ]);
        }
    }
}
