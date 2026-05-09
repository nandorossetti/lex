<?php

namespace App\Http\Controllers\Proceedings;

use App\Actions\Proceedings\UpsertProceeding;
use App\Http\Controllers\Controller;
use App\Http\Requests\Proceedings\UpdateProceedingRequest;
use App\Models\Proceeding;
use Illuminate\Http\RedirectResponse;

class UpdateController extends Controller
{
    public function __invoke(UpdateProceedingRequest $request, Proceeding $proceeding, UpsertProceeding $upsert): RedirectResponse
    {
        $case = $proceeding->legalCase()->firstOrFail();
        $upsert($case, $request->validated(), $proceeding, $request->user());

        return redirect()
            ->route('cases.show', $case)
            ->with('status', 'Procedimiento actualizado.');
    }
}
