<?php

namespace App\Http\Controllers\Proceedings;

use App\Actions\Proceedings\UpsertProceeding;
use App\Http\Controllers\Controller;
use App\Http\Requests\Proceedings\StoreProceedingRequest;
use App\Models\LegalCase;
use Illuminate\Http\RedirectResponse;

class StoreController extends Controller
{
    public function __invoke(StoreProceedingRequest $request, LegalCase $case, UpsertProceeding $upsert): RedirectResponse
    {
        $upsert($case, $request->validated(), null, $request->user());

        return redirect()
            ->route('cases.show', $case)
            ->with('status', 'Procedimiento añadido al expediente.');
    }
}
