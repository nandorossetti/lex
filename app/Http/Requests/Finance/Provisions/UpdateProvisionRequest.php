<?php

namespace App\Http\Requests\Finance\Provisions;

use App\Enums\PaymentMethod;
use App\Enums\ProvisionStatus;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación de actualización de provisión (Fase 7).
 *
 * `received_amount <= requested_amount + tolerancia`. Si el cliente
 * paga de más, el exceso se modela como pago global, no como provisión.
 */
class UpdateProvisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $provision = $this->route('provision');

        return $provision !== null && $this->user()?->can('update', $provision) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'requested_amount' => ['sometimes', 'numeric', 'min:0', 'decimal:0,2'],
            'received_amount' => ['sometimes', 'numeric', 'min:0', 'decimal:0,2', $this->receivedNotExceedsRequested()],
            'requested_at' => ['sometimes', 'date'],
            'received_at' => ['nullable', 'date'],
            'concept' => ['sometimes', 'string', 'max:255'],
            'status' => ['sometimes', Rule::in(ProvisionStatus::values())],
            'payment_method' => ['nullable', Rule::in(PaymentMethod::values())],
            'document_id' => ['nullable', 'integer', 'exists:documents,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    private function receivedNotExceedsRequested(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            $provision = $this->route('provision');
            $requested = (float) $this->input('requested_amount', $provision?->requested_amount ?? 0);
            $received = (float) $value;
            $tolerance = (float) config('lex.finance.provision_overflow_tolerance', 0);

            if ($received > $requested + $tolerance) {
                $fail('La cantidad recibida no puede exceder la cantidad solicitada.');
            }
        };
    }
}
