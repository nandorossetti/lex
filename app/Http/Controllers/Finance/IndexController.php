<?php

namespace App\Http\Controllers\Finance;

use App\Enums\InvoiceStatus;
use App\Enums\ProvisionStatus;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Provision;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dashboard económico global del despacho (Fase 7). Sólo visible con
 * `finance.view` (admin/dirección/abogado/administrativo/contabilidad).
 *
 * Métricas iniciales:
 *  - Total cobrado en el año en curso.
 *  - Total facturado (emitida+cobrada) año en curso.
 *  - Saldo pendiente global (facturas emitidas no cobradas).
 *  - Provisiones solicitadas pendientes.
 *  - Últimas facturas emitidas.
 *  - Últimos pagos recibidos.
 */
class IndexController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $year = (int) now()->format('Y');

        $cobradoYTD = (string) DB::table('payments')
            ->whereNull('deleted_at')
            ->whereYear('paid_at', $year)
            ->sum('amount');

        $facturadoYTD = (string) DB::table('invoices')
            ->whereNull('deleted_at')
            ->whereIn('status', [
                InvoiceStatus::Emitida->value,
                InvoiceStatus::Cobrada->value,
            ])
            ->whereYear('issued_at', $year)
            ->sum('total_amount');

        $pendienteGlobal = (string) DB::table('invoices')
            ->whereNull('deleted_at')
            ->where('status', InvoiceStatus::Emitida->value)
            ->sum('total_amount');

        $cobradoEmitidasPendientes = (string) DB::table('payments')
            ->join('invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->whereNull('payments.deleted_at')
            ->whereNull('invoices.deleted_at')
            ->where('invoices.status', InvoiceStatus::Emitida->value)
            ->sum('payments.amount');

        $pendiente = Money::sub(
            Money::normalize($pendienteGlobal === '' ? '0' : $pendienteGlobal, Money::SCALE_INTERNAL),
            Money::normalize($cobradoEmitidasPendientes === '' ? '0' : $cobradoEmitidasPendientes, Money::SCALE_INTERNAL),
            Money::SCALE_INTERNAL,
        );

        if (Money::cmp($pendiente, '0', Money::SCALE_INTERNAL) < 0) {
            $pendiente = '0';
        }

        $latestInvoices = Invoice::query()
            ->with('client')
            ->whereIn('status', [InvoiceStatus::Emitida->value, InvoiceStatus::Cobrada->value])
            ->latest('issued_at')
            ->limit(10)
            ->get();

        $latestPayments = Payment::query()
            ->with('client', 'case')
            ->latest('paid_at')
            ->limit(10)
            ->get();

        $pendingProvisions = Provision::query()
            ->with('case', 'client')
            ->whereIn('status', [
                ProvisionStatus::Solicitada->value,
                ProvisionStatus::ParcialmenteRecibida->value,
            ])
            ->latest('requested_at')
            ->limit(10)
            ->get();

        return Inertia::render('finance/index', [
            'metrics' => [
                'year' => $year,
                'total_cobrado_ytd' => Money::normalize($cobradoYTD === '' ? '0' : $cobradoYTD),
                'total_facturado_ytd' => Money::normalize($facturadoYTD === '' ? '0' : $facturadoYTD),
                'total_pendiente' => Money::normalize($pendiente),
            ],
            'latestInvoices' => $latestInvoices->map(fn (Invoice $i) => [
                'id' => $i->id,
                'invoice_number' => $i->invoice_number,
                'issued_at' => optional($i->issued_at)->toDateString(),
                'total_amount' => (string) $i->total_amount,
                'status' => $i->status instanceof InvoiceStatus ? $i->status->value : $i->status,
                'client_name' => $i->client?->display_name,
            ])->all(),
            'latestPayments' => $latestPayments->map(fn (Payment $p) => [
                'id' => $p->id,
                'amount' => (string) $p->amount,
                'paid_at' => optional($p->paid_at)->toDateString(),
                'client_name' => $p->client?->display_name,
                'case_number' => $p->case?->number,
            ])->all(),
            'pendingProvisions' => $pendingProvisions->map(fn (Provision $p) => [
                'id' => $p->id,
                'requested_amount' => (string) $p->requested_amount,
                'received_amount' => (string) $p->received_amount,
                'status' => $p->status instanceof ProvisionStatus ? $p->status->value : $p->status,
                'case_number' => $p->case?->number,
                'client_name' => $p->client?->display_name,
            ])->all(),
        ]);
    }
}
