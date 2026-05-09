<?php

namespace App\Http\Controllers\Documents;

use App\Actions\Documents\UploadDocument;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\StoreDocumentRequest;
use App\Models\LegalCase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class StoreController extends Controller
{
    public function __invoke(StoreDocumentRequest $request, LegalCase $case, UploadDocument $upload): RedirectResponse
    {
        Gate::authorize('view', $case);

        $document = $upload(
            $case,
            $request->validated(),
            $request->file('file'),
            $request->user(),
        );

        return redirect()
            ->route('cases.show', $case)
            ->with('status', 'Documento subido: '.$document->title);
    }
}
