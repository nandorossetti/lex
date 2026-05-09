<?php

namespace App\Actions\Finance;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\LegalCase;
use App\Models\User;
use App\Services\Finance\InvoiceTotalsCalculator;
use Illuminate\Support\Facades\DB;

/**
 * Crea una factura en estado `borrador` (Fase 7).
 *
 * Reglas:
 *  - El cliente NO envía totales: los recalcula el backend con
 *    InvoiceTotalsCalculator. Cualquier campo `*_amount` del payload se
 *    ignora.
 *  - El número de factura SOLO se asigna al emitir (IssueInvoice). En
 *    borrador queda `null`.
 *  - El caso es opcional: una factura puede ser global del cliente.
 */
class CreateInvoiceDraft
{
    public function __construct(private readonly InvoiceTotalsCalculator $calculator) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __invoke(array $payload, User $user, ?LegalCase $case = null): Invoice
    {
        /** @var list<array<string, mixed>> $linesInput */
        $linesInput = $payload['lines'] ?? [];

        $totals = $this->calculator->calculate($linesInput);

        return DB::transaction(function () use ($payload, $user, $case, $totals) {
            /** @var Invoice $invoice */
            $invoice = Invoice::query()->create([
                'case_id' => $case?->getKey() ?? ($payload['case_id'] ?? null),
                'client_id' => $payload['client_id'],
                'invoice_number' => null,
                'issued_at' => null,
                'status' => InvoiceStatus::Borrador->value,
                'base_amount' => $totals->base,
                'vat_amount' => $totals->vat,
                'withholding_amount' => $totals->withholding,
                'total_amount' => $totals->total,
                'pdf_document_id' => $payload['pdf_document_id'] ?? null,
                'notes' => $payload['notes'] ?? null,
                'created_by' => $user->getKey(),
            ]);

            foreach ($totals->lines as $row) {
                InvoiceLine::query()->create([
                    'invoice_id' => $invoice->id,
                    'description' => $row['description'],
                    'quantity' => $row['quantity'],
                    'unit_price' => $row['unit_price'],
                    'tax_rate' => $row['tax_rate'],
                    'withholding_rate' => $row['withholding_rate'],
                    'line_total' => $row['line_total'],
                ]);
            }

            return $invoice->refresh();
        });
    }
}
