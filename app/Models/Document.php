<?php

namespace App\Models;

use App\Enums\ConfidentialityLevel;
use App\Enums\DocumentStatus;
use App\Enums\DocumentTypeEnum;
use App\Enums\OcrStatus;
use App\Support\Concerns\Auditable;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Documento jurídico (CLAUDE.md sec. 7.8 + Fase 4).
 *
 * - El binario vive en disco privado, referenciado por `storage_disk` y
 *   `storage_path` que apuntan SIEMPRE a la versión actual (`current_version`).
 * - Las versiones históricas viven en `document_versions` (append-only).
 * - `ocr_text` y `metadata` son sensibles: pueden contener PII (nombres,
 *   importes, fechas extraídas por la IA). Se redactan en audit_logs.
 */
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'documents';

    protected $guarded = [];

    /** @var array<string, array<int, string>|string> */
    protected array $auditable = [
        'action_prefix' => 'document',
        // ocr_text puede contener PII y la metadata IA también; se omiten en
        // los logs (la fila ya existe con su entity_id).
        'sensitive' => ['ocr_text', 'metadata'],
        'created_log_keys' => ['document_type', 'status', 'confidentiality_level', 'mime_type'],
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'document_date' => 'date',
            'document_type' => DocumentTypeEnum::class,
            'status' => DocumentStatus::class,
            'confidentiality_level' => ConfidentialityLevel::class,
            'ocr_status' => OcrStatus::class,
        ];
    }

    // -----------------------------------------------------------------
    // Relaciones
    // -----------------------------------------------------------------

    public function case(): BelongsTo
    {
        return $this->belongsTo(LegalCase::class, 'case_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return HasMany<DocumentVersion> */
    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class, 'document_id')->orderByDesc('version');
    }

    /** @return HasOne<DocumentVersion> */
    public function currentVersion(): HasOne
    {
        return $this->hasOne(DocumentVersion::class, 'document_id')
            ->whereColumn('version', 'documents.current_version');
    }

    // -----------------------------------------------------------------
    // Reglas de dominio
    // -----------------------------------------------------------------

    /**
     * Confidencialidad efectiva: el máximo entre la del documento y la del
     * caso. Si el caso es null o no se ha cargado, devuelve la del documento.
     *
     * Permite que un caso muy_confidencial blinde TODOS sus documentos
     * automáticamente, incluso los que se subieron como `normal`.
     */
    public function effectiveConfidentiality(): ConfidentialityLevel
    {
        $own = $this->confidentiality_level instanceof ConfidentialityLevel
            ? $this->confidentiality_level
            : ConfidentialityLevel::tryFrom((string) $this->confidentiality_level)
                ?? ConfidentialityLevel::Normal;

        $case = $this->case;
        if ($case === null) {
            return $own;
        }

        $caseLevel = $case->confidentiality_level instanceof ConfidentialityLevel
            ? $case->confidentiality_level
            : ConfidentialityLevel::tryFrom((string) $case->confidentiality_level)
                ?? ConfidentialityLevel::Normal;

        return $caseLevel->level() >= $own->level() ? $caseLevel : $own;
    }

    // -----------------------------------------------------------------
    // Scopes — preparado para Fase 8 (búsqueda global)
    // -----------------------------------------------------------------

    /**
     * Búsqueda libre sobre `title` + `ocr_text` aprovechando el índice GIN
     * tsvector('spanish') creado en la migración (Fase 4).
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->whereRaw(
            "to_tsvector('spanish', coalesce(title,'') || ' ' || coalesce(ocr_text,'')) @@ plainto_tsquery('spanish', ?)",
            [$term],
        );
    }
}
