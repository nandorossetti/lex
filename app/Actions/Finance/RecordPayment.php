<?php

namespace App\Actions\Finance;

use App\Enums\InvoiceStatus;
use App\Events\PaymentRecorded;
use App\Models\Invoice;
use App\Models\LegalCase;
use App\Models\Payment;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Registra un pago (Fase 7).
 *
 * Reglas:
 *  - El `client_id` se ignora del payload y se toma del caso (defensa).
 *  - Si el pago se vincula a una factura, se calcula si la cubre por
 *    completo y, en ese caso, marca la factura como `cobrada`.
 *  - Las validaciones (importe positivo, factura no anulada, no excederla)
 *    las hace `StorePaymentRequest`. Esta action confía en su payload pero
 *    re-aplica la transición de estado de la factura dentro de la
 *    transacción para evitar race conditions.
 */
class RecordPayment
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __invoke(LegalCase $case, array $payload, User $user): Payment
    {
        $amount = Money::normalize((string) ($payload['amount'] ?? '0'));

        return DB::transaction(function () use ($case, $payload, $user, $amount) {
            /** @var Payment $payment */
            $payment = Payment::query()->create([
                'case_id' => $case->getKey(),
                'client_id' => $case->client_id,
                'invoice_id' => $payload['invoice_id'] ?? null,
                'amount' => $amount,
                'paid_at' => $payload['paid_at'] ?? now()->toDateString(),
                'concept' => $payload['concept'] ?? null,
                'payment_method' => $payload['payment_method'],
                'payer_name' => $payload['payer_name'] ?? null,
                'received_by' => $payload['received_by'] ?? $user->getKey(),
                'document_id' => $payload['document_id'] ?? null,
                'notes' => $payload['notes'] ?? null,
                'created_by' => $user->getKey(),
            ]);

            if (! empty($payload['invoice_id'])) {
                $this->maybeMarkInvoiceCobrada((int) $payload['invoice_id']);
            }

            event(new PaymentRecorded($payment, $user));

            return $payment->refresh();
        });
    }

    private function maybeMarkInvoiceCobrada(int $invoiceId): void
    {
        /** @var Invoice|null $invoice */
        $invoice = Invoice::query()->lockForUpdate()->find($invoiceId);

        if ($invoice === null) {
            return;
        }

        $status = $invoice->status instanceof InvoiceStatus
            ? $invoice->status
            : InvoiceStatus::tryFrom((string) $invoice->status);

        if ($status !== InvoiceStatus::Emitida) {
            return;
        }

        $sumPaid = (string) DB::table('payments')
            ->where('invoice_id', $invoiceId)
            ->whereNull('deleted_at')
            ->sum('amount');

        $sumPaid = Money::normalize($sumPaid === '' ? '0' : $sumPaid);
        $total = Money::normalize((string) $invoice->total_amount);

        if (Money::cmp($sumPaid, $total) >= 0) {
            $invoice->update(['status' => InvoiceStatus::Cobrada->value]);
        }
    }
}
