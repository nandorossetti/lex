<?php

namespace App\Services\Finance;

use App\Enums\InvoiceStatus;
use App\Models\LegalCase;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Calculadora de saldos financieros por expediente (Fase 7 — ADR-0011).
 *
 * Reglas:
 *  - Sumas hechas con `SUM()` SQL, NUNCA en bucle PHP (precisión + perf).
 *  - Resultados en string decimal "1234.50" (formato persistencia).
 *  - Ignora soft-deletes (whereNull deleted_at).
 *  - Las facturas en estado `borrador` y `anulada` NO cuentan como
 *    facturado (CLAUDE.md sec. 15: "no anuladas"; los borradores no se han
 *    emitido).
 *
 * Fórmula (sec. 15 CLAUDE.md):
 *   total_pendiente = total_facturado - total_cobrado    (clamp >= 0)
 *   saldo_cliente   = total_cobrado + total_provisionado_recibido
 *                     - total_facturado - total_gastos
 */
class FinanceCalculator
{
    public function caseBalance(LegalCase $case): CaseBalanceDto
    {
        $caseId = $case->getKey();

        $cobrado = (string) DB::table('payments')
            ->where('case_id', $caseId)
            ->whereNull('deleted_at')
            ->sum('amount');

        $provisionado = (string) DB::table('provisions')
            ->where('case_id', $caseId)
            ->whereNull('deleted_at')
            ->sum('received_amount');

        $gastos = (string) DB::table('expenses')
            ->where('case_id', $caseId)
            ->whereNull('deleted_at')
            ->sum('amount');

        $facturado = (string) DB::table('invoices')
            ->where('case_id', $caseId)
            ->whereNull('deleted_at')
            ->whereIn('status', [
                InvoiceStatus::Emitida->value,
                InvoiceStatus::Cobrada->value,
            ])
            ->sum('total_amount');

        $cobrado = Money::normalize($cobrado === '' ? '0' : $cobrado, Money::SCALE_INTERNAL);
        $provisionado = Money::normalize($provisionado === '' ? '0' : $provisionado, Money::SCALE_INTERNAL);
        $gastos = Money::normalize($gastos === '' ? '0' : $gastos, Money::SCALE_INTERNAL);
        $facturado = Money::normalize($facturado === '' ? '0' : $facturado, Money::SCALE_INTERNAL);

        $pendiente = Money::sub($facturado, $cobrado, Money::SCALE_INTERNAL);
        // Clamp >= 0: si el cliente ha pagado más que lo facturado, el
        // pendiente es 0 (el exceso queda reflejado en saldoCliente).
        if (Money::cmp($pendiente, '0', Money::SCALE_INTERNAL) < 0) {
            $pendiente = '0';
        }

        $saldo = Money::sub(
            Money::add($cobrado, $provisionado, Money::SCALE_INTERNAL),
            Money::add($facturado, $gastos, Money::SCALE_INTERNAL),
            Money::SCALE_INTERNAL,
        );

        return new CaseBalanceDto(
            totalCobrado: Money::normalize($cobrado, Money::SCALE_PERSIST),
            totalProvisionadoRecibido: Money::normalize($provisionado, Money::SCALE_PERSIST),
            totalGastos: Money::normalize($gastos, Money::SCALE_PERSIST),
            totalFacturado: Money::normalize($facturado, Money::SCALE_PERSIST),
            totalPendiente: Money::normalize($pendiente, Money::SCALE_PERSIST),
            saldoCliente: Money::normalize($saldo, Money::SCALE_PERSIST),
        );
    }
}
