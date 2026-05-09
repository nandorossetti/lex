<?php

namespace App\Http\Controllers\CaseParties;

use App\Actions\CaseParties\AddPartyToCase;
use App\Http\Controllers\Controller;
use App\Http\Requests\CaseParties\StoreCasePartyRequest;
use App\Models\LegalCase;
use Illuminate\Http\RedirectResponse;

class StoreController extends Controller
{
    public function __invoke(StoreCasePartyRequest $request, LegalCase $case, AddPartyToCase $add): RedirectResponse
    {
        $add($case, $request->validated(), $request->user());

        return redirect()
            ->route('cases.show', $case)
            ->with('status', 'Parte añadida al expediente.');
    }
}
