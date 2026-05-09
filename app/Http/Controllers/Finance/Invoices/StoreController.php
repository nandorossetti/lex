<?php

namespace App\Http\Controllers\Finance\Invoices;

use App\Actions\Finance\CreateInvoiceDraft;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Invoices\StoreInvoiceRequest;
use Illuminate\Http\RedirectResponse;

class StoreController extends Controller
{
    public function __invoke(StoreInvoiceRequest $request, CreateInvoiceDraft $action): RedirectResponse
    {
        $invoice = $action($request->validated(), $request->user());

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('status', 'Borrador de factura creado.');
    }
}
