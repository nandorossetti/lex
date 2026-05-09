<?php

namespace App\Http\Controllers\DocumentVersions;

use App\Actions\Documents\UploadNewVersion;
use App\Http\Controllers\Controller;
use App\Http\Requests\DocumentVersions\StoreDocumentVersionRequest;
use App\Models\Document;
use Illuminate\Http\RedirectResponse;

class StoreController extends Controller
{
    public function __invoke(
        StoreDocumentVersionRequest $request,
        Document $document,
        UploadNewVersion $upload,
    ): RedirectResponse {
        $upload(
            $document,
            $request->file('file'),
            (string) $request->input('change_note'),
            $request->user(),
        );

        return redirect()
            ->route('documents.show', $document)
            ->with('status', 'Nueva versión subida.');
    }
}
