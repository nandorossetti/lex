<?php

namespace App\Http\Controllers\Documents;

use App\Enums\AuditAction;
use App\Enums\OcrStatus;
use App\Http\Controllers\Controller;
use App\Jobs\AnalyzeDocumentJob;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Relanza el análisis IA (OCR + extracción) sobre la versión actual
 * del documento. Resetea `ocr_status` a `pending` y encola el job.
 *
 * - Autorización delega en la policy `update` (subir versión nueva ya
 *   exige ese permiso, así que tiene sentido para relanzar análisis).
 * - El propio `AnalyzeDocumentJob` aplica las salvaguardas Art. 9 y
 *   mime-skip — si la confidencialidad o el mime no se procesan,
 *   acabará en `skipped` igualmente, sin tocar Anthropic.
 */
class ReanalyzeController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(Request $request, Document $document): RedirectResponse
    {
        Gate::authorize('update', $document);

        $previous = $document->ocr_status?->value;

        // No usamos la relación `currentVersion()` porque su
        // `whereColumn(..., 'documents.current_version')` solo funciona
        // como subconsulta del eager load. Buscamos directo por el
        // número de versión actual.
        $currentVersion = $document->versions()
            ->where('version', $document->current_version)
            ->first();

        // Backfill: los documentos promocionados desde email/LexNET en
        // versiones previas se creaban sin DocumentVersion asociada.
        // Si falta, la creamos con los datos del propio Document.
        if ($currentVersion === null) {
            $currentVersion = DocumentVersion::create([
                'document_id' => $document->id,
                'version' => $document->current_version ?? 1,
                'uploaded_by' => $document->uploaded_by,
                'storage_disk' => $document->storage_disk,
                'storage_path' => $document->storage_path,
                'mime_type' => $document->mime_type,
                'size_bytes' => $document->size_bytes,
                'checksum' => $document->checksum,
                'change_note' => 'Versión inicial reconstruida.',
            ]);
        }

        $document->ocr_status = OcrStatus::Pending->value;
        $document->save();

        AnalyzeDocumentJob::dispatch($currentVersion->id);

        $this->audit->record(
            AuditAction::DocumentOcrCompleted,
            $document,
            ['ocr_status' => $previous],
            ['ocr_status' => OcrStatus::Pending->value],
            [
                'reason' => 'manual_reanalyze',
                'version' => $document->current_version,
            ],
            $request->user()->getKey(),
        );

        return back()->with(
            'status',
            'Análisis IA encolado. El estado se actualizará en unos segundos.',
        );
    }
}
