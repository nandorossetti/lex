<?php

namespace App\Http\Controllers\Communications;

use App\Actions\Communications\DeleteCommunication;
use App\Http\Controllers\Controller;
use App\Models\Communication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DestroyController extends Controller
{
    public function __invoke(Request $request, Communication $communication, DeleteCommunication $delete): RedirectResponse
    {
        Gate::authorize('delete', $communication);

        $caseId = (int) $communication->case_id;
        $delete($communication);

        return redirect()
            ->route('cases.show', $caseId)
            ->with('status', 'Comunicación eliminada.');
    }
}
