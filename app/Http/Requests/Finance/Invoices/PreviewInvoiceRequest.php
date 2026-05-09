<?php

namespace App\Http\Requests\Finance\Invoices;

use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Endpoint público (autenticado) para previsualizar totales sin persistir
 * la factura. Usado por el editor de líneas en el frontend (Fase 7).
 *
 * Mismas reglas que `StoreInvoiceRequest` excepto que el cliente y el caso
 * son opcionales: la preview es cálculo puro.
 */
class PreviewInvoiceRequest extends FormRequest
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
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'lines.*.tax_rate' => ['required', 'numeric', Rule::in(['0', '0.00', '4', '4.00', '10', '10.00', '21', '21.00', 0, 4, 10, 21])],
            'lines.*.withholding_rate' => ['nullable', 'numeric', Rule::in(['0', '0.00', '7', '7.00', '15', '15.00', '19', '19.00', 0, 7, 15, 19])],
        ];
    }
}
