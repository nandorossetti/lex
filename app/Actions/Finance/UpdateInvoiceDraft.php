<?php

namespace App\Actions\Finance;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\User;
use App\Services\Finance\InvoiceTotalsCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Actualiza una factura en borrador (Fase 7). Sustituye las líneas y
 * recalcula los totales en bcmath. Solo es invocable mientras el status
 * sigue siendo `borrador`: además de la policy, la action revalida el
 * estado defensivamente porque el `Gate::before` de admin saltea las
 * policies y una factura emitida no debe poder reescribirse (integridad
 * fiscal), igual que IssueInvoice/CancelInvoice.
 */
class UpdateInvoiceDraft
{
    public function __construct(private readonly InvoiceTotalsCalculator $calculator) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __invoke(Invoice $invoice, array $payload, User $user): Invoice
    {
        $status = $invoice->status instanceof InvoiceStatus
            ? $invoice->status
            : InvoiceStatus::tryFrom((string) $invoice->status);

        if ($status !== InvoiceStatus::Borrador) {
            throw ValidationException::withMessages([
                'status' => 'Solo las facturas en borrador pueden modificarse.',
            ]);
        }

        /** @var list<array<string, mixed>> $linesInput */
        $linesInput = $payload['lines'] ?? [];
        $totals = $this->calculator->calculate($linesInput);

        return DB::transaction(function () use ($invoice, $payload, $totals) {
            $invoice->fill([
                'case_id' => array_key_exists('case_id', $payload) ? $payload['case_id'] : $invoice->case_id,
                'client_id' => $payload['client_id'] ?? $invoice->client_id,
                'base_amount' => $totals->base,
                'vat_amount' => $totals->vat,
                'withholding_amount' => $totals->withholding,
                'total_amount' => $totals->total,
                'notes' => array_key_exists('notes', $payload) ? $payload['notes'] : $invoice->notes,
            ]);

            $invoice->save();

            // Estrategia simple: borrar y recrear las líneas. Mantenerlas y
            // diferenciarlas multiplica complejidad sin valor en MVP.
            InvoiceLine::query()->where('invoice_id', $invoice->id)->delete();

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
