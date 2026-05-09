<?php

namespace App\Http\Controllers\Cases;

use App\Actions\Cases\UpdateCase;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cases\UpdateCaseRequest;
use App\Models\LegalCase;
use Illuminate\Http\RedirectResponse;

class UpdateController extends Controller
{
    public function __invoke(UpdateCaseRequest $request, LegalCase $case, UpdateCase $updateCase): RedirectResponse
    {
        $updateCase($case, $request->validated(), $request->user());

        return redirect()
            ->route('cases.show', $case)
            ->with('status', 'Expediente actualizado.');
    }
}
