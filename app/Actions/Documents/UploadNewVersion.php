<?php

namespace App\Actions\Documents;

use App\Enums\AuditAction;
use App\Enums\OcrStatus;
use App\Jobs\AnalyzeDocumentJob;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use App\Services\Documents\StorageServiceInterface;
use App\Services\Security\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Acción de dominio: subir una versión nueva de un Document existente.
 *
 *  - Reutiliza el UUID estable del documento (extraído del `storage_path`
 *    actual o del campo `metadata.document_uuid` si está disponible).
 *  - Persiste binario en `cases/{Y}/{caseId}/documents/{uuid}/v{n+1}.{ext}`.
 *  - Actualiza `current_version`, `mime_type`, `size_bytes`, `checksum`.
 *    NO toca `ocr_text`/`ocr_status` (se reanaliza vía job nuevo).
 *  - Audita `document.version_uploaded`.
 *  - Despacha AnalyzeDocumentJob para la nueva versión.
 */
class UploadNewVersion
{
    public function __construct(
        private readonly StorageServiceInterface $storage,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(Document $document, UploadedFile $file, string $changeNote, User $user): Document
    {
        return DB::transaction(function () use ($document, $file, $changeNote, $user): Document {
            $case = $document->case;
            if ($case === null) {
                throw new RuntimeException('Documento sin caso asociado: no se puede versionar.');
            }

            $documentUuid = $this->resolveDocumentUuid($document);
            $newVersion = ((int) $document->current_version) + 1;

            $stored = $this->storage->store($file, $case, $documentUuid, $newVersion);

            /** @var DocumentVersion $version */
            $version = DocumentVersion::query()->create([
                'document_id' => $document->id,
                'version' => $newVersion,
                'uploaded_by' => $user->getKey(),
                'storage_disk' => $stored->disk,
                'storage_path' => $stored->path,
                'mime_type' => $stored->mime,
                'size_bytes' => $stored->size,
                'checksum' => $stored->checksum,
                'change_note' => $changeNote,
            ]);

            // B-3 Fase 4: resetear estado OCR para evitar "OCR fantasma" si el
            // job de la versión anterior está aún `processing`. La versión
            // antigua NO se reanaliza; el job nuevo correrá sobre v_n+1.
            $document->fill([
                'current_version' => $newVersion,
                'storage_disk' => $stored->disk,
                'storage_path' => $stored->path,
                'mime_type' => $stored->mime,
                'size_bytes' => $stored->size,
                'checksum' => $stored->checksum,
                'ocr_status' => OcrStatus::Pending->value,
                'ocr_text' => null,
            ])->save();

            $this->audit->record(
                AuditAction::DocumentVersionUploaded,
                $document,
                [],
                [],
                [
                    'document_version_id' => $version->id,
                    'version' => $newVersion,
                ],
                $user->getKey(),
            );

            AnalyzeDocumentJob::dispatch($version->id);

            return $document->fresh(['versions', 'case', 'uploader']) ?? $document;
        });
    }

    /**
     * Recupera el UUID estable del documento. Estrategia:
     *  1. `metadata.document_uuid` (lo grabó UploadDocument).
     *  2. Regex sobre el path actual.
     * Si ninguna funciona se lanza excepción: silenciar el fallo crearía
     * directorios `documents/{uuidNuevo}/v2.ext` huérfanos y rompería la
     * promesa "UUID estable entre versiones" (importante #4 code-review F4).
     */
    private function resolveDocumentUuid(Document $document): string
    {
        $metadata = is_array($document->metadata) ? $document->metadata : [];
        $stored = $metadata['document_uuid'] ?? null;
        if (is_string($stored) && preg_match('/^[a-f0-9-]{36}$/i', $stored)) {
            return $stored;
        }

        if (preg_match(
            '#documents/(?P<uuid>[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12})/#i',
            (string) $document->storage_path,
            $matches,
        )) {
            return strtolower($matches['uuid']);
        }

        throw new RuntimeException(
            sprintf('No se puede determinar el UUID estable del documento %d. Documento legado: requiere migración manual.', $document->id),
        );
    }
}
