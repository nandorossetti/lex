<?php

namespace App\Http\Requests\Finance\Payments;

use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación de actualización de pago (Fase 7).
 *
 * Cambios admitidos en el MVP: importe, fecha, concepto, método, payer_name,
 * notes y document_id. El `invoice_id` no se cambia desde aquí — si se
 * registró mal, se anula y se crea uno nuevo.
 */
class UpdatePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $payment = $this->route('payment');

        return $payment !== null && $this->user()?->can('update', $payment) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount' => ['sometimes', 'numeric', 'gt:0', 'decimal:0,2'],
            'paid_at' => ['sometimes', 'date'],
            'concept' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['sometimes', Rule::in(PaymentMethod::values())],
            'payer_name' => ['nullable', 'string', 'max:255'],
            'received_by' => ['nullable', 'integer', 'exists:users,id'],
            'document_id' => ['nullable', 'integer', 'exists:documents,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
