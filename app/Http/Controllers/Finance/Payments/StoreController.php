<?php

namespace App\Http\Controllers\Finance\Payments;

use App\Actions\Finance\RecordPayment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Payments\StorePaymentRequest;
use App\Models\LegalCase;
use Illuminate\Http\RedirectResponse;

class StoreController extends Controller
{
    public function __invoke(StorePaymentRequest $request, LegalCase $case, RecordPayment $action): RedirectResponse
    {
        $action($case, $request->validated(), $request->user());

        return redirect()
            ->route('cases.show', $case)
            ->with('status', 'Pago registrado.');
    }
}
