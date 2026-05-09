<?php

namespace App\Http\Controllers\Finance\Provisions;

use App\Http\Controllers\Controller;
use App\Models\Provision;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DestroyController extends Controller
{
    public function __invoke(Request $request, Provision $provision): RedirectResponse
    {
        Gate::authorize('delete', $provision);

        $caseId = $provision->case_id;
        $provision->delete();

        return redirect()
            ->route('cases.show', $caseId)
            ->with('status', 'Provisión anulada.');
    }
}
