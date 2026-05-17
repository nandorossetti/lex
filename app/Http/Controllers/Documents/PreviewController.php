<?php

namespace App\Http\Controllers\Documents;

use App\Enums\AuditAction;
use App\Enums\ConfidentialityLevel;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Http\Request;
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
        $user = $request->user();

        // El stream de preview es un vector de exfiltración equivalente a
        // la descarga: si la policy `view` rechaza, se audita igual que
        // DownloadController (sec. 11 — accesos denegados a documentos).
        if ($user === null || ! $user->can('view', $document)) {
            $this->audit->record(
                AuditAction::DocumentAccessDenied,
                $document,
                [],
                [],
                [
                    'role' => $this->primaryRoleOf($user),
                    'document_id' => $document->id,
                    'requested_by_user_id' => $user?->getKey(),
                    'context' => 'preview',
                ],
                $user?->getKey(),
            );

            abort(403);
        }

        // ?version=N permite previsualizar versiones anteriores desde
        // la tabla de versiones. Si no se pide o coincide con la
        // actual, se sirve el binario del propio Document.
        $requestedVersion = $request->integer('version');
        $version = $requestedVersion > 0 && $requestedVersion !== (int) $document->current_version
            ? $document->versions()->where('version', $requestedVersion)->first()
            : null;

        abort_if($requestedVersion > 0 && $version === null && $requestedVersion !== (int) $document->current_version, 404);

        $effective = $document->effectiveConfidentiality();
        if ($effective->isAtLeast(ConfidentialityLevel::MuyConfidencial)) {
            $this->audit->record(
                AuditAction::DocumentViewed,
                $document,
                [],
                [],
                [
                    'confidentiality_level' => $effective->value,
                    'version' => $version?->version ?? $document->current_version,
                ],
                $request->user()?->getKey(),
            );
        }

        $disk = Storage::disk($version?->storage_disk ?? $document->storage_disk);
        $path = (string) ($version?->storage_path ?? $document->storage_path);
        $mime = ($version?->mime_type ?? $document->mime_type) ?: 'application/octet-stream';

        // Content-Length desde el disco real, NO desde el modelo. Hubo
        // un bug histórico (documentos promocionados desde email) en el
        // que `size_bytes` traía el tamaño del header MIME inflado y al
        // declarar más bytes de los enviados el navegador interpretaba
        // el PDF como truncado (visor vacío).
        $fallback = $version instanceof DocumentVersion
            ? (int) $version->size_bytes
            : (int) $document->size_bytes;
        $realSize = $disk->exists($path) ? (int) $disk->size($path) : $fallback;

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

        $response->headers->set('Content-Type', $mime);
        $response->headers->set('Content-Length', (string) $realSize);
        $response->headers->set('Cache-Control', 'no-store, max-age=0, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    /**
     * Rol "principal" del usuario para diagnosticar accesos denegados,
     * priorizando el más restrictivo (coherente con DownloadController).
     */
    private function primaryRoleOf(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        $priority = [
            UserRole::SoloLectura->value,
            UserRole::ColaboradorExterno->value,
            UserRole::Contabilidad->value,
            UserRole::Administrativo->value,
            UserRole::Abogado->value,
            UserRole::Direccion->value,
            UserRole::Admin->value,
        ];

        foreach ($priority as $role) {
            if ($user->hasRole($role)) {
                return $role;
            }
        }

        return null;
    }
}
