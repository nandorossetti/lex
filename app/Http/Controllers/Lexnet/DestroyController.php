<?php

namespace App\Http\Controllers\Lexnet;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\LexnetNotification;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * Elimina una notificación LexNET y los binarios asociados que NO han
 * sido promocionados al gestor documental. Si un archivo se promocionó a
 * `documents`, conservamos el binario (lo gestiona Documents) y solo
 * borramos el registro `lexnet_notification_files` (cascade onDelete).
 */
class DestroyController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(Request $request, LexnetNotification $lexnet): RedirectResponse
    {
        Gate::authorize('delete', $lexnet);

        $files = $lexnet->files()->get();

        DB::transaction(function () use ($lexnet, $files, $request) {
            foreach ($files as $file) {
                if ($file->document_id !== null) {
                    continue; // el binario lo conserva Documents.
                }

                $disk = Storage::disk($file->storage_disk);
                if ($disk->exists($file->storage_path)) {
                    $disk->delete($file->storage_path);
                }
            }

            $payload = [
                'lexnet_id' => $lexnet->id,
                'external_id' => $lexnet->external_id,
                'files_count' => $files->count(),
            ];

            $lexnet->delete();

            $this->audit->record(
                AuditAction::LexnetDeleted,
                $lexnet,
                [],
                [],
                $payload,
                $request->user()->getKey(),
            );
        });

        return redirect()
            ->route('lexnet.index')
            ->with('status', 'Notificación eliminada.');
    }
}
