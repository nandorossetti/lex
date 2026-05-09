<?php

namespace App\Http\Requests\Finance\Payments;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Validación de alta de pago (Fase 7).
 *
 * Reglas críticas:
 *  - Importe > 0.
 *  - Si el pago tiene `invoice_id`:
 *      · La factura no puede estar anulada.
 *      · `(SUM(payments.amount) + amount) <= invoices.total_amount`.
 *      · El cliente del caso debe coincidir con el `client_id` de la
 *        factura (defensa anti-cross-client).
 */
class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $case = $this->route('case');

        return $case !== null && $this->user()?->can('create', [Payment::class, $case]) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'paid_at' => ['required', 'date'],
            'concept' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['required', Rule::in(PaymentMethod::values())],
            'payer_name' => ['nullable', 'string', 'max:255'],
            'received_by' => ['nullable', 'integer', 'exists:users,id'],
            'document_id' => ['nullable', 'integer', 'exists:documents,id'],
            'invoice_id' => ['nullable', 'integer', 'exists:invoices,id', $this->invoiceConsistencyRule()],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    private function invoiceConsistencyRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            /** @var Invoice|null $invoice */
            $invoice = Invoice::query()->find($value);

            if ($invoice === null) {
                return; // 'exists' ya falla.
            }

            $status = $invoice->status instanceof InvoiceStatus
                ? $invoice->status
                : InvoiceStatus::tryFrom((string) $invoice->status);

            if ($status === InvoiceStatus::Anulada) {
                $fail('No se pueden registrar pagos sobre facturas anuladas.');

                return;
            }

            if ($status === InvoiceStatus::Borrador) {
                $fail('No se pueden registrar pagos sobre facturas en borrador.');

                return;
            }

            $case = $this->route('case');
            if ($case !== null && (int) $invoice->client_id !== (int) $case->client_id) {
                $fail('La factura pertenece a otro cliente.');

                return;
            }

            $sumPaid = (string) DB::table('payments')
                ->where('invoice_id', $invoice->id)
                ->whereNull('deleted_at')
                ->sum('amount');

            $sumPaid = Money::normalize($sumPaid === '' ? '0' : $sumPaid);
            $amount = Money::normalize((string) $this->input('amount', 0));
            $next = Money::add($sumPaid, $amount, Money::SCALE_INTERNAL);

            if (Money::cmp($next, (string) $invoice->total_amount, Money::SCALE_INTERNAL) > 0) {
                $fail('El importe del pago supera el saldo pendiente de la factura.');
            }
        };
    }
}
