<?php

namespace App\Http\Controllers\Finance\Invoices;

use App\Actions\Finance\UpdateInvoiceDraft;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Invoices\UpdateInvoiceRequest;
use App\Models\Invoice;
use Illuminate\Http\RedirectResponse;

class UpdateController extends Controller
{
    public function __invoke(UpdateInvoiceRequest $request, Invoice $invoice, UpdateInvoiceDraft $action): RedirectResponse
    {
        $action($invoice, $request->validated(), $request->user());

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('status', 'Borrador actualizado.');
    }
}
