<?php

namespace App\Http\Controllers\Finance\Invoices;

use App\Actions\Finance\CancelInvoice;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CancelController extends Controller
{
    public function __invoke(Request $request, Invoice $invoice, CancelInvoice $action): RedirectResponse
    {
        Gate::authorize('cancel', $invoice);

        $reason = $request->input('reason');
        $action($invoice, $request->user(), is_string($reason) ? $reason : null);

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('status', 'Factura anulada.');
    }
}
