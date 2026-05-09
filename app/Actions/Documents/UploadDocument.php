<?php

namespace App\Actions\Documents;

use App\Enums\AuditAction;
use App\Enums\ConfidentialityLevel;
use App\Enums\DocumentStatus;
use App\Enums\DocumentTypeEnum;
use App\Enums\OcrStatus;
use App\Jobs\AnalyzeDocumentJob;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\LegalCase;
use App\Models\User;
use App\Services\Documents\StorageServiceInterface;
use App\Services\Security\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Acción de dominio: crear un Document (v1) en un expediente.
 *
 * - Genera UUID estable de documento (estable entre versiones).
 * - Persiste binario via StorageServiceInterface en la ruta canónica.
 * - Hereda confidencialidad del caso si el payload no la trae.
 * - Audita `document.uploaded`.
 * - Despacha `AnalyzeDocumentJob` salvo si el mime está en
 *   `analyzer_skip_mimes` (en cuyo caso marca `ocr_status = skipped`).
 */
class UploadDocument
{
    public function __construct(
        private readonly StorageServiceInterface $storage,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function __invoke(LegalCase $case, array $data, UploadedFile $file, User $user): Document
    {
        return DB::transaction(function () use ($case, $data, $file, $user): Document {
            $documentUuid = (string) Str::uuid();

            $stored = $this->storage->store($file, $case, $documentUuid, 1);

            // Confidencialidad: hereda del caso si el payload no la trae.
            if (! isset($data['confidentiality_level']) || $data['confidentiality_level'] === '' || $data['confidentiality_level'] === null) {
                $caseLevel = $case->confidentiality_level instanceof ConfidentialityLevel
                    ? $case->confidentiality_level->value
                    : (string) ($case->confidentiality_level ?? ConfidentialityLevel::Normal->value);
                $data['confidentiality_level'] = $caseLevel;
            }

            $skipMimes = (array) config('lex.documents.analyzer_skip_mimes', []);
            $shouldSkip = in_array($stored->mime, $skipMimes, true);

            /** @var Document $document */
            $document = Document::query()->create([
                'case_id' => $case->id,
                'client_id' => $data['client_id'] ?? null,
                'uploaded_by' => $user->getKey(),
                'title' => (string) $data['title'],
                'original_filename' => $file->getClientOriginalName(),
                'storage_disk' => $stored->disk,
                'storage_path' => $stored->path,
                'mime_type' => $stored->mime,
                'size_bytes' => $stored->size,
                'checksum' => $stored->checksum,
                'document_type' => (string) $data['document_type'],
                'status' => $data['status'] ?? DocumentStatus::Final->value,
                'confidentiality_level' => $data['confidentiality_level'],
                'document_date' => $data['document_date'] ?? null,
                'ocr_status' => $shouldSkip ? OcrStatus::Skipped->value : OcrStatus::Pending->value,
                'ocr_text' => null,
                'current_version' => 1,
                'metadata' => [
                    'document_uuid' => $documentUuid,
                ],
            ]);

            /** @var DocumentVersion $version */
            $version = DocumentVersion::query()->create([
                'document_id' => $document->id,
                'version' => 1,
                'uploaded_by' => $user->getKey(),
                'storage_disk' => $stored->disk,
                'storage_path' => $stored->path,
                'mime_type' => $stored->mime,
                'size_bytes' => $stored->size,
                'checksum' => $stored->checksum,
                'change_note' => null,
            ]);

            $this->audit->record(
                AuditAction::DocumentUploaded,
                $document,
                [],
                [],
                [
                    'case_id' => $case->id,
                    'document_type' => $document->document_type instanceof DocumentTypeEnum
                        ? $document->document_type->value
                        : (string) $document->document_type,
                    'document_version_id' => $version->id,
                ],
                $user->getKey(),
            );

            if (! $shouldSkip) {
                AnalyzeDocumentJob::dispatch($version->id);
            }

            return $document->fresh(['versions', 'case', 'uploader']) ?? $document;
        });
    }
}
