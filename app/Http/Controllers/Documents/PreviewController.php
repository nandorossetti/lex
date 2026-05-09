<?php

namespace App\Http\Controllers\Documents;

use App\Enums\AuditAction;
use App\Enums\ConfidentialityLevel;
use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Services\Security\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Vista previa inline del documento.
 *
 * - Sin Content-Disposition: attachment (queremos que el navegador renderice).
 * - Cache-Control: no-store (los documentos sensibles no se cachean).
 * - Auditoría document.viewed solo si effectiveConfidentiality
 *   ≥ muy_confidencial (sec. 11 — minimización).
 */
class PreviewController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(Request $request, Document $document): StreamedResponse
    {
        Gate::authorize('view', $document);

        $effective = $document->effectiveConfidentiality();
        if ($effective->isAtLeast(ConfidentialityLevel::MuyConfidencial)) {
            $this->audit->record(
                AuditAction::DocumentViewed,
                $document,
                [],
                [],
                ['confidentiality_level' => $effective->value],
                $request->user()?->getKey(),
            );
        }

        $disk = Storage::disk($document->storage_disk);
        $path = (string) $document->storage_path;

        $response = new StreamedResponse(function () use ($disk, $path): void {
            $stream = $disk->readStream($path);
            if ($stream === null) {
                return;
            }
            fpassthru($stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        });

        $response->headers->set('Content-Type', $document->mime_type ?: 'application/octet-stream');
        $response->headers->set('Content-Length', (string) $document->size_bytes);
        $response->headers->set('Cache-Control', 'no-store, max-age=0, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
