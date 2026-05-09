<?php

namespace App\Http\Controllers\Imports;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Jobs\ExecuteImportJob;
use App\Models\Import;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Dispara la creación real de Clients/Cases a partir de las filas válidas.
 *
 * Idempotencia: el job marca cada `import_rows.status='executed'` solo cuando
 * crea la entidad. Re-ejecutar la importación NO duplica entidades porque
 * `ImportProcessor::execute()` salta filas ya executed.
 */
class ExecuteController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(Request $request, Import $import): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null || ! $user->can('settings.manage'), 403);

        if (! in_array($import->status, ['validated', 'completed'], true)) {
            return back()->with('error', 'La importación aún no está validada.');
        }

        $this->audit->record(
            AuditAction::ImportExecuted,
            $import,
            [],
            [],
            ['filename' => $import->filename, 'type' => $import->type],
        );

        ExecuteImportJob::dispatch($import->id);

        return redirect()
            ->route('imports.show', $import)
            ->with('status', 'Importación lanzada. Las entidades se crean en segundo plano.');
    }
}
