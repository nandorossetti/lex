<?php

namespace App\Http\Requests\Finance\Invoices;

use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación de alta de factura (Fase 7).
 *
 * Reglas:
 *  - Líneas: ≥1, qty>0, unit_price≥0.
 *  - tax_rate ∈ {0, 4, 10, 21}.
 *  - withholding_rate ∈ {0, 7, 15, 19}.
 *  - El cliente NO envía totales: el backend los calcula con
 *    InvoiceTotalsCalculator. Cualquier `*_amount` se ignora.
 */
class StoreInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Invoice::class) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'case_id' => ['nullable', 'integer', 'exists:cases,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'lines.*.tax_rate' => ['required', 'numeric', Rule::in(['0', '0.00', '4', '4.00', '10', '10.00', '21', '21.00', 0, 4, 10, 21])],
            'lines.*.withholding_rate' => ['nullable', 'numeric', Rule::in(['0', '0.00', '7', '7.00', '15', '15.00', '19', '19.00', 0, 7, 15, 19])],
        ];
    }

    public function messages(): array
    {
        return [
            'lines.*.tax_rate.in' => 'El tipo de IVA admitido es 0, 4, 10 o 21.',
            'lines.*.withholding_rate.in' => 'La retención admitida es 0, 7, 15 o 19.',
            'lines.required' => 'Una factura debe contener al menos una línea.',
            'lines.min' => 'Una factura debe contener al menos una línea.',
        ];
    }
}
