<?php

namespace App\Http\Requests\Finance\Invoices;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación de actualización de factura en borrador (Fase 7).
 * La InvoicePolicy restringe `update` a status='borrador'.
 */
class UpdateInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $invoice = $this->route('invoice');

        return $invoice !== null && $this->user()?->can('update', $invoice) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'client_id' => ['sometimes', 'integer', 'exists:clients,id'],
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
}
