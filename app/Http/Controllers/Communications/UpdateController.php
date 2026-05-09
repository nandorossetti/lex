<?php

namespace App\Http\Controllers\Communications;

use App\Actions\Communications\UpdateCommunication;
use App\Http\Controllers\Controller;
use App\Http\Requests\Communications\UpdateCommunicationRequest;
use App\Models\Communication;
use Illuminate\Http\RedirectResponse;

class UpdateController extends Controller
{
    public function __invoke(UpdateCommunicationRequest $request, Communication $communication, UpdateCommunication $update): RedirectResponse
    {
        $update($communication, $request->validated());

        return redirect()
            ->route('cases.show', $communication->case_id)
            ->with('status', 'Comunicación actualizada.');
    }
}
