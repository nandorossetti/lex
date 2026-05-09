<?php

namespace App\Http\Controllers\Communications;

use App\Actions\Communications\CreateCommunication;
use App\Http\Controllers\Controller;
use App\Http\Requests\Communications\StoreCommunicationRequest;
use App\Models\LegalCase;
use Illuminate\Http\RedirectResponse;

class StoreController extends Controller
{
    public function __invoke(StoreCommunicationRequest $request, LegalCase $case, CreateCommunication $create): RedirectResponse
    {
        $create($case, $request->validated(), $request->user());

        return redirect()
            ->route('cases.show', $case)
            ->with('status', 'Comunicación registrada.');
    }
}
