<?php

namespace App\Http\Controllers\Finance\Provisions;

use App\Actions\Finance\RecordProvision;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Provisions\StoreProvisionRequest;
use App\Models\LegalCase;
use Illuminate\Http\RedirectResponse;

class StoreController extends Controller
{
    public function __invoke(StoreProvisionRequest $request, LegalCase $case, RecordProvision $action): RedirectResponse
    {
        $action($case, $request->validated(), $request->user());

        return redirect()
            ->route('cases.show', $case)
            ->with('status', 'Provisión registrada.');
    }
}
