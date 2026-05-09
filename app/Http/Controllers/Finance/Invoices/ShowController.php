<?php

namespace App\Http\Controllers\Finance\Invoices;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ShowController extends Controller
{
    public function __invoke(Request $request, Invoice $invoice): Response
    {
        Gate::authorize('view', $invoice);

        $invoice->load(['client', 'case', 'lines', 'payments']);

        $user = $request->user();

        return Inertia::render('invoices/show', [
            'invoice' => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'status' => $invoice->status instanceof InvoiceStatus ? $invoice->status->value : $invoice->status,
                'issued_at' => optional($invoice->issued_at)->toDateString(),
                'base_amount' => (string) $invoice->base_amount,
                'vat_amount' => (string) $invoice->vat_amount,
                'withholding_amount' => (string) $invoice->withholding_amount,
                'total_amount' => (string) $invoice->total_amount,
                'notes' => $invoice->notes,
                'client' => $invoice->client ? [
                    'id' => $invoice->client->id,
                    'display_name' => $invoice->client->display_name,
                ] : null,
                'case' => $invoice->case ? [
                    'id' => $invoice->case->id,
                    'number' => $invoice->case->number,
                    'title' => $invoice->case->title,
                ] : null,
            ],
            'lines' => $invoice->lines->map(fn (InvoiceLine $line) => [
                'id' => $line->id,
                'description' => $line->description,
                'quantity' => (string) $line->quantity,
                'unit_price' => (string) $line->unit_price,
                'tax_rate' => (string) $line->tax_rate,
                'withholding_rate' => (string) $line->withholding_rate,
                'line_total' => (string) $line->line_total,
            ])->all(),
            'payments' => $invoice->payments->map(fn (Payment $p) => [
                'id' => $p->id,
                'amount' => (string) $p->amount,
                'paid_at' => optional($p->paid_at)->toDateString(),
                'payment_method' => $p->payment_method?->value ?? $p->payment_method,
                'concept' => $p->concept,
            ])->all(),
            'permissions' => [
                'canEdit' => $user !== null && $user->can('update', $invoice),
                'canIssue' => $user !== null && $user->can('issue', $invoice),
                'canCancel' => $user !== null && $user->can('cancel', $invoice),
                'canDelete' => $user !== null && $user->can('delete', $invoice),
            ],
            'options' => [
                'statuses' => array_map(fn (InvoiceStatus $s) => [
                    'value' => $s->value,
                    'label' => $s->label(),
                ], InvoiceStatus::cases()),
            ],
        ]);
    }
}
