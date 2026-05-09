<?php

namespace App\Http\Controllers\Finance\Payments;

use App\Actions\Finance\VoidPayment;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DestroyController extends Controller
{
    public function __invoke(Request $request, Payment $payment, VoidPayment $action): RedirectResponse
    {
        Gate::authorize('delete', $payment);

        $caseId = $payment->case_id;
        $action($payment, $request->user());

        return redirect()
            ->route('cases.show', $caseId)
            ->with('status', 'Pago anulado.');
    }
}
