<?php

namespace App\Http\Controllers\Documents;

use App\Enums\AuditAction;
use App\Enums\ConfidentialityLevel;
use App\Enums\DocumentStatus;
use App\Enums\DocumentTypeEnum;
use App\Enums\OcrStatus;
use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Services\Security\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ShowController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(Request $request, Document $document): Response
    {
        Gate::authorize('view', $document);

        $document->load(['case', 'uploader', 'versions.uploader']);

        // Auditoría de visualización solo para confidencialidad efectiva
        // ≥ muy_confidencial (sec. 11 — minimización de logs).
        $effective = $document->effectiveConfidentiality();
        if ($effective->isAtLeast(ConfidentialityLevel::MuyConfidencial)) {
            $this->audit->record(
                AuditAction::DocumentViewed,
                $document,
                [],
                [],
                [
                    'confidentiality_level' => $effective->value,
                ],
                $request->user()?->getKey(),
            );
        }

        $user = $request->user();

        return Inertia::render('documents/show', [
            'document' => $this->present($document),
            'versions' => $document->versions->map(fn (DocumentVersion $v) => [
                'id' => $v->id,
                'version' => (int) $v->version,
                'uploaded_by' => $v->uploader ? [
                    'id' => $v->uploader->id,
                    'name' => $v->uploader->name,
                ] : null,
                'mime_type' => $v->mime_type,
                'size_bytes' => (int) $v->size_bytes,
                'checksum' => $v->checksum,
                'change_note' => $v->change_note,
                'created_at' => optional($v->created_at)->toIso8601String(),
            ])->all(),
            'permissions' => [
                'canDownload' => $user !== null && $user->can('download', $document),
                'canUploadVersion' => $user !== null && $user->can('update', $document),
                'canDelete' => $user !== null && $user->can('delete', $document),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Document $document): array
    {
        return [
            'id' => $document->id,
            'title' => $document->title,
            'original_filename' => $document->original_filename,
            'mime_type' => $document->mime_type,
            'size_bytes' => (int) $document->size_bytes,
            'checksum' => $document->checksum,
            'document_type' => $document->document_type instanceof DocumentTypeEnum
                ? $document->document_type->value
                : $document->document_type,
            'status' => $document->status instanceof DocumentStatus
                ? $document->status->value
                : $document->status,
            'confidentiality_level' => $document->confidentiality_level instanceof ConfidentialityLevel
                ? $document->confidentiality_level->value
                : $document->confidentiality_level,
            'effective_confidentiality' => $document->effectiveConfidentiality()->value,
            'document_date' => optional($document->document_date)->toDateString(),
            'ocr_status' => $document->ocr_status instanceof OcrStatus
                ? $document->ocr_status->value
                : (string) $document->ocr_status,
            // Resumen editable del documento (lo rellena la IA al
            // analizar, o el usuario en el form de subida). NO se
            // envía `ocr_text` al frontend — solo se usa server-side
            // para búsqueda full-text.
            'summary' => $document->summary,
            // Sugerencias de la IA (fechas, importes, partes, suggested_type).
            'metadata' => $document->metadata,
            'current_version' => (int) $document->current_version,
            'case' => $document->case ? [
                'id' => $document->case->id,
                'number' => $document->case->number,
            ] : null,
            'uploader' => $document->uploader ? [
                'id' => $document->uploader->id,
                'name' => $document->uploader->name,
            ] : null,
        ];
    }
}
