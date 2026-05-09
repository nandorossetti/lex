<?php

namespace App\Actions\Finance;

use App\Enums\AuditAction;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Anula una factura (Fase 7). Funciona desde cualquier estado distinto de
 * `anulada`. Una factura anulada no admite nuevos pagos (lo controla
 * `StorePaymentRequest`).
 *
 * No se borra: queda con `status='anulada'` para conservar trazabilidad
 * fiscal. La policy `cancel` exige `finance.cancelInvoice` (admin/dirección).
 */
class CancelInvoice
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(Invoice $invoice, User $user, ?string $reason = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $user, $reason) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            $status = $invoice->status instanceof InvoiceStatus
                ? $invoice->status
                : InvoiceStatus::tryFrom((string) $invoice->status);

            if ($status === InvoiceStatus::Anulada) {
                throw ValidationException::withMessages([
                    'status' => 'La factura ya está anulada.',
                ]);
            }

            $invoice->update([
                'status' => InvoiceStatus::Anulada->value,
            ]);

            $this->audit->record(
                AuditAction::InvoiceCancelled,
                $invoice,
                old: ['status' => $status?->value],
                new: ['status' => InvoiceStatus::Anulada->value],
                metadata: $reason !== null && $reason !== '' ? ['reason' => $reason] : [],
                userId: $user->getKey(),
            );

            return $invoice->refresh();
        });
    }
}
