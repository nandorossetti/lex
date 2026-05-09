<?php

namespace App\Http\Controllers\Cases;

use App\Actions\Cases\ArchiveCase;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cases\ArchiveCaseRequest;
use App\Models\LegalCase;
use Illuminate\Http\RedirectResponse;

class ArchiveController extends Controller
{
    public function __invoke(ArchiveCaseRequest $request, LegalCase $case, ArchiveCase $archiveCase): RedirectResponse
    {
        $archiveCase($case, $request->string('reason')->toString(), $request->user());

        return redirect()
            ->route('cases.show', $case)
            ->with('status', 'Expediente archivado.');
    }
}
