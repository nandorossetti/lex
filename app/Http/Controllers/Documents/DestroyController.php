<?php

namespace App\Http\Controllers\Documents;

use App\Actions\Documents\DeleteDocument;
use App\Http\Controllers\Controller;
use App\Models\Document;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DestroyController extends Controller
{
    public function __invoke(Request $request, Document $document, DeleteDocument $delete): RedirectResponse
    {
        Gate::authorize('delete', $document);

        $caseId = $document->case_id;

        $delete($document, $request->user());

        if ($caseId !== null) {
            return redirect()
                ->route('cases.show', $caseId)
                ->with('status', 'Documento eliminado.');
        }

        return redirect()
            ->route('dashboard')
            ->with('status', 'Documento eliminado.');
    }
}
