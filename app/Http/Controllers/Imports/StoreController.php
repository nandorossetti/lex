<?php

namespace App\Http\Controllers\Imports;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Imports\StoreImportRequest;
use App\Jobs\ValidateImportJob;
use App\Models\Import;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Sube un CSV/Excel para validación posterior (Fase 9).
 *
 * Reglas:
 *  - Solo admin (`settings.manage`).
 *  - El fichero se guarda en disco privado (`local_private`).
 *  - El procesado real lo hace `ValidateImportJob` (fuera del request).
 *  - Audit `import.created`.
 */
class StoreController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(StoreImportRequest $request): RedirectResponse
    {
        $file = $request->file('file');
        $type = (string) $request->input('type', 'clients_cases');

        $disk = 'local_private';
        $uuid = (string) Str::uuid();
        $path = "imports/{$uuid}/".$file->getClientOriginalName();

        Storage::disk($disk)->putFileAs(
            "imports/{$uuid}",
            $file,
            $file->getClientOriginalName(),
        );

        $import = Import::create([
            'type' => $type,
            'filename' => (string) $file->getClientOriginalName(),
            'storage_disk' => $disk,
            'storage_path' => $path,
            'status' => 'uploaded',
            'uploaded_by' => $request->user()->getKey(),
            'total_rows' => 0,
            'valid_rows' => 0,
            'error_rows' => 0,
            'metadata' => null,
        ]);

        $this->audit->record(
            AuditAction::ImportCreated,
            $import,
            [],
            [],
            ['filename' => $file->getClientOriginalName(), 'type' => $type],
        );

        ValidateImportJob::dispatch($import->id);

        return redirect()
            ->route('imports.show', $import)
            ->with('status', 'Importación subida. Validación en curso.');
    }
}
