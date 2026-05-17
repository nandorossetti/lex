<?php

namespace App\Jobs;

use App\Enums\AuditAction;
use App\Enums\ConfidentialityLevel;
use App\Enums\OcrStatus;
use App\Models\DocumentVersion;
use App\Services\Documents\DocumentAnalysisServiceInterface;
use App\Services\Documents\NullDocumentAnalyzer;
use App\Services\Security\AuditLogger;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Análisis OCR / IA del documento (CLAUDE.md sec. 14).
 *
 * Resuelve el adaptador via container (`DocumentAnalysisServiceInterface`):
 *  - en modo `null` marca el documento como `skipped` sin tocar red,
 *  - en modo `claude` invoca a Anthropic.
 *
 * Reintentos:
 *  - `tries = 3` con backoff exponencial 60s / 5min / 15min.
 *  - Tras agotar reintentos, Laravel invoca `failed()` que marca el documento
 *    `failed` y registra el audit `document.ocr_failed` con la causa.
 */
class AnalyzeDocumentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Reintentos por job (alineado con `lex.documents.analyzer_max_retries`). */
    public int $tries = 3;

    /**
     * Whitelist de claves aceptadas en `documents.metadata` provenientes
     * del analizador IA. Cualquier clave fuera de esta lista se descarta
     * y queda registrada en el canal `anthropic` como `dropped_keys`.
     *
     * Bloqueante security audit Fase 4 #2 (B6): la IA puede devolver
     * `partes_full`, `dnis`, `direcciones`, `notas_libres` con PII de
     * terceros sin valor operativo. Restringimos al contrato mínimo.
     */
    private const ALLOWED_METADATA_KEYS = [
        'fechas',
        'importes',
        'partes_count',
        'suggested_type',
        // Resumen ejecutivo redactado por la IA. No contiene PII por
        // diseño del prompt — describe el tipo de documento, partes y
        // hechos relevantes en lenguaje claro, sin DNIs ni direcciones.
        'summary',
        // Título corto descriptivo sugerido por la IA.
        'title',
        // Estado sugerido (borrador, final, firmado, presentado…).
        'suggested_status',
        // Fecha principal ISO elegida por la IA (no la primera de
        // `fechas`, que puede ser una cita histórica de norma legal).
        'document_date',
    ];

    public function __construct(public int $documentVersionId) {}

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(DocumentAnalysisServiceInterface $analyzer, AuditLogger $audit): void
    {
        $version = DocumentVersion::query()->find($this->documentVersionId);
        if ($version === null) {
            return;
        }

        $document = $version->document;
        if ($document === null) {
            return;
        }

        // Solo procesamos la versión que es la "actual" del documento. Si en
        // medio del run llega una v+1 más nueva, esta versión ya no aporta.
        if ((int) $document->current_version !== (int) $version->version) {
            return;
        }

        // Modo Null: marcar skipped sin contactar Anthropic.
        if ($analyzer instanceof NullDocumentAnalyzer) {
            $document->ocr_status = OcrStatus::Skipped->value;
            $document->save();

            return;
        }

        // Filtro Art. 9 RGPD (security audit Fase 4 bloqueante #1):
        // No enviamos a Anthropic documentos cuya confidencialidad efectiva
        // (max documento↔caso) esté en `analyzer_skip_levels`. Por defecto:
        // `especialmente_protegido`. Configurable en `config/lex.php`.
        $effective = $document->effectiveConfidentiality();
        $skipLevels = (array) config('lex.documents.analyzer_skip_levels', [
            ConfidentialityLevel::EspecialmenteProtegido->value,
        ]);
        if (in_array($effective->value, $skipLevels, true)) {
            $document->ocr_status = OcrStatus::Skipped->value;
            $document->save();
            $audit->record(
                AuditAction::DocumentOcrCompleted,
                $document,
                [],
                [],
                [
                    'document_version_id' => $version->id,
                    'reason' => 'art9_protected',
                    'confidentiality_level' => $effective->value,
                ],
            );

            return;
        }

        $document->ocr_status = OcrStatus::Processing->value;
        $document->save();

        $result = $analyzer->analyze($version);

        // Persistir resultado.
        $document->ocr_text = $result->text;
        $existingMetadata = is_array($document->metadata) ? $document->metadata : [];

        // B6 — Whitelist sobre metadata IA: solo persistimos las claves
        // del contrato. Cualquier extra se descarta (y se loggea sin PII
        // en el canal `anthropic` para detectar derivas del prompt).
        [$filtered, $droppedKeys] = self::filterMetadataWhitelist($result->metadata);

        if ($droppedKeys !== []) {
            Log::channel('anthropic')->info('analyzer.metadata_keys_dropped', [
                'document_id' => $document->id,
                'document_version_id' => $version->id,
                'dropped_keys' => $droppedKeys,
            ]);
        }

        $document->metadata = array_merge($existingMetadata, $filtered);
        $document->ocr_status = OcrStatus::Done->value;
        $document->save();

        $audit->record(
            AuditAction::DocumentOcrCompleted,
            $document,
            [],
            [],
            [
                'document_version_id' => $version->id,
                'suggested_type' => $result->suggestedType,
                'confidence' => $result->confidence,
            ],
        );

        // B6 — Si el documento es ≥ muy_confidencial, dejamos huella de
        // que la IA ha tocado su metadata. Cuenta como acceso a contenido
        // sensible aunque sea un sistema, no un humano.
        if ($effective->level() >= ConfidentialityLevel::MuyConfidencial->level()) {
            $audit->record(
                AuditAction::CaseViewedSensitive,
                $document,
                [],
                [],
                [
                    'document_version_id' => $version->id,
                    'reason' => 'ocr_metadata_update',
                    'confidentiality_level' => $effective->value,
                ],
            );
        }
    }

    /**
     * Filtra `metadata` IA dejando solo las claves de
     * `ALLOWED_METADATA_KEYS`. Devuelve [filtered, droppedKeys].
     *
     * @param  array<string,mixed>  $metadata
     * @return array{0: array<string,mixed>, 1: list<string>}
     */
    private static function filterMetadataWhitelist(array $metadata): array
    {
        $filtered = [];
        $dropped = [];
        foreach ($metadata as $key => $value) {
            if (in_array($key, self::ALLOWED_METADATA_KEYS, true)) {
                $filtered[$key] = $value;
            } else {
                $dropped[] = (string) $key;
            }
        }

        return [$filtered, $dropped];
    }

    public function failed(Throwable $e): void
    {
        $version = DocumentVersion::query()->find($this->documentVersionId);
        if ($version === null) {
            return;
        }

        $document = $version->document;
        if ($document === null) {
            return;
        }

        $document->ocr_status = OcrStatus::Failed->value;
        $document->save();

        app(AuditLogger::class)->record(
            AuditAction::DocumentOcrFailed,
            $document,
            [],
            [],
            [
                'document_version_id' => $version->id,
                'error_class' => $e::class,
                'error_message' => self::sanitizeErrorMessage($e->getMessage()),
            ],
        );
    }

    /**
     * Importante #9 code-review F4: el mensaje del proveedor IA puede contener
     * fragmentos del payload o tokens. Truncamos y redactamos posibles
     * patrones tipo `sk-ant-…` antes de persistirlos en `audit_logs`.
     */
    private static function sanitizeErrorMessage(string $message): string
    {
        $redacted = preg_replace('/sk-ant-[A-Za-z0-9_-]+/', 'sk-ant-***', $message) ?? $message;

        return Str::limit($redacted, 500);
    }
}
