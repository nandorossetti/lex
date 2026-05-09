<?php

namespace App\Actions\Finance;

use App\Enums\AuditAction;
use App\Enums\InvoiceStatus;
use App\Events\InvoiceIssued;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Finance\InvoiceNumberGenerator;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Emite una factura: borrador → emitida (Fase 7).
 *
 * Reglas (la policy ya las valida; aquí se reaplican defensivamente):
 *  - Estado actual debe ser `borrador`.
 *  - Debe tener al menos una línea.
 *  - Asigna `invoice_number` con `InvoiceNumberGenerator`.
 *  - Asigna `issued_at = today` si no llegó en payload.
 *  - Audit log explícito `invoice.issued` (acción de dominio, no sólo
 *    `invoice.updated`).
 *  - Dispara InvoiceIssued.
 */
class IssueInvoice
{
    public function __construct(
        private readonly InvoiceNumberGenerator $numberGenerator,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(Invoice $invoice, User $user, ?string $issuedAt = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $user, $issuedAt) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            $status = $invoice->status instanceof InvoiceStatus
                ? $invoice->status
                : InvoiceStatus::tryFrom((string) $invoice->status);

            if ($status !== InvoiceStatus::Borrador) {
                throw ValidationException::withMessages([
                    'status' => 'Solo las facturas en borrador pueden emitirse.',
                ]);
            }

            if ($invoice->lines()->count() === 0) {
                throw ValidationException::withMessages([
                    'lines' => 'Una factura emitida debe tener al menos una línea.',
                ]);
            }

            $invoice->update([
                'invoice_number' => $this->numberGenerator->next(),
                'issued_at' => $issuedAt ?? now()->toDateString(),
                'status' => InvoiceStatus::Emitida->value,
            ]);

            $this->audit->record(
                AuditAction::InvoiceIssued,
                $invoice,
                old: [],
                new: [
                    'status' => InvoiceStatus::Emitida->value,
                    'invoice_number' => $invoice->invoice_number,
                ],
                userId: $user->getKey(),
            );

            event(new InvoiceIssued($invoice, $user));

            return $invoice->refresh();
        });
    }
}
