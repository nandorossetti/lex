<?php

namespace App\Http\Controllers\CaseParties;

use App\Actions\CaseParties\RemovePartyFromCase;
use App\Http\Controllers\Controller;
use App\Models\CaseParty;
use App\Models\LegalCase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DestroyController extends Controller
{
    public function __invoke(Request $request, LegalCase $case, CaseParty $party, RemovePartyFromCase $remove): RedirectResponse
    {
        abort_unless((int) $party->case_id === (int) $case->id, 404);
        Gate::authorize('delete', $party);

        $remove($party, $request->user());

        return redirect()
            ->route('cases.show', $case)
            ->with('status', 'Parte eliminada.');
    }
}
