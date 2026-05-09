<?php

namespace App\Http\Controllers\CaseParties;

use App\Actions\CaseParties\UpdateCaseParty;
use App\Http\Controllers\Controller;
use App\Http\Requests\CaseParties\UpdateCasePartyRequest;
use App\Models\CaseParty;
use App\Models\LegalCase;
use Illuminate\Http\RedirectResponse;

class UpdateController extends Controller
{
    public function __invoke(UpdateCasePartyRequest $request, LegalCase $case, CaseParty $party, UpdateCaseParty $update): RedirectResponse
    {
        abort_unless((int) $party->case_id === (int) $case->id, 404);

        $update($party, $request->validated(), $request->user());

        return redirect()
            ->route('cases.show', $case)
            ->with('status', 'Parte actualizada.');
    }
}
