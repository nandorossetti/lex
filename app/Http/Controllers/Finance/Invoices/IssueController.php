<?php

namespace App\Http\Controllers\Finance\Invoices;

use App\Actions\Finance\IssueInvoice;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class IssueController extends Controller
{
    public function __invoke(Request $request, Invoice $invoice, IssueInvoice $action): RedirectResponse
    {
        Gate::authorize('issue', $invoice);

        $action($invoice, $request->user());

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('status', 'Factura emitida.');
    }
}
