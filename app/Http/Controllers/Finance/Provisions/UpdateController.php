<?php

namespace App\Http\Controllers\Finance\Provisions;

use App\Actions\Finance\UpdateProvision;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Provisions\UpdateProvisionRequest;
use App\Models\Provision;
use Illuminate\Http\RedirectResponse;

class UpdateController extends Controller
{
    public function __invoke(UpdateProvisionRequest $request, Provision $provision, UpdateProvision $action): RedirectResponse
    {
        $action($provision, $request->validated(), $request->user());

        return redirect()
            ->route('cases.show', $provision->case_id)
            ->with('status', 'Provisión actualizada.');
    }
}
