<?php

namespace App\Http\Controllers\Finance\Payments;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Payments\UpdatePaymentRequest;
use App\Models\Payment;
use Illuminate\Http\RedirectResponse;

class UpdateController extends Controller
{
    public function __invoke(UpdatePaymentRequest $request, Payment $payment): RedirectResponse
    {
        $payment->update($request->validated());

        return redirect()
            ->route('cases.show', $payment->case_id)
            ->with('status', 'Pago actualizado.');
    }
}
