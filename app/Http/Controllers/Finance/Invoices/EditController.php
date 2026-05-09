<?php

namespace App\Http\Controllers\Finance\Invoices;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class EditController extends Controller
{
    public function __invoke(Request $request, Invoice $invoice): Response
    {
        Gate::authorize('update', $invoice);

        $invoice->load(['client', 'case', 'lines']);

        return Inertia::render('invoices/edit', [
            'invoice' => [
                'id' => $invoice->id,
                'client_id' => $invoice->client_id,
                'case_id' => $invoice->case_id,
                'status' => $invoice->status instanceof InvoiceStatus ? $invoice->status->value : $invoice->status,
                'notes' => $invoice->notes,
            ],
            'lines' => $invoice->lines->map(fn (InvoiceLine $line) => [
                'id' => $line->id,
                'description' => $line->description,
                'quantity' => (string) $line->quantity,
                'unit_price' => (string) $line->unit_price,
                'tax_rate' => (string) $line->tax_rate,
                'withholding_rate' => (string) $line->withholding_rate,
            ])->all(),
            'defaults' => [
                'tax_rates' => [0, 4, 10, 21],
                'withholding_rates' => [0, 7, 15, 19],
            ],
        ]);
    }
}
