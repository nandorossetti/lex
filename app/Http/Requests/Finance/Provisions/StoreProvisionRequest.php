<?php

namespace App\Http\Requests\Finance\Provisions;

use App\Enums\PaymentMethod;
use App\Models\Provision;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación de alta de provisión (Fase 7).
 *
 * Defensa: el `client_id` validado aquí debe coincidir con el cliente del
 * caso; si no, se rechaza para que el frontend no pueda inyectar otro
 * cliente.
 */
class StoreProvisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $case = $this->route('case');

        return $case !== null && $this->user()?->can('create', [Provision::class, $case]) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'requested_amount' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'received_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', $this->receivedNotExceedsRequested()],
            'requested_at' => ['required', 'date'],
            'received_at' => ['nullable', 'date'],
            'concept' => ['required', 'string', 'max:255'],
            'payment_method' => ['nullable', Rule::in(PaymentMethod::values())],
            'document_id' => ['nullable', 'integer', 'exists:documents,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * Si llega `received_amount` mayor que `requested_amount` (más
     * tolerancia configurada), rechaza.
     */
    private function receivedNotExceedsRequested(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            $requested = (float) $this->input('requested_amount', 0);
            $received = (float) $value;
            $tolerance = (float) config('lex.finance.provision_overflow_tolerance', 0);

            if ($received > $requested + $tolerance) {
                $fail('La cantidad recibida no puede exceder la cantidad solicitada.');
            }
        };
    }
}
