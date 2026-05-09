<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla `documents` (Fase 4). Fuente de verdad: CLAUDE.md sección 7.8.
     *
     * Almacena la metadata estable del documento (la versión "actual" se
     * referencia mediante `current_version` y la entrada correspondiente de
     * `document_versions`). El binario nunca se guarda en BD: vive en disco
     * privado `local_private` (ADR-0006), referenciado por `storage_disk` +
     * `storage_path`.
     *
     * Borrado:
     *   - `case_id` cascadeOnDelete: el documento muere con el expediente
     *     (los expedientes son softDeletes, así que la cascada solo dispara
     *     en borrado físico real).
     *   - `client_id` cascadeOnDelete: idem para documentos vinculados solo
     *     a un cliente (sin expediente).
     *   - `uploaded_by` restrictOnDelete: no se puede borrar un usuario con
     *     documentos a su nombre — preserva la trazabilidad de la subida.
     *   - softDeletes activado: el archivado lógico no sustituye a la
     *     auditoría (que vive en `audit_logs`).
     *
     * Enums (string libres en BD; mapeo a enums de aplicación lo añadirá
     * backend en pasos posteriores de la Fase 4):
     *   - `document_type`  -> DocumentTypeEnum
     *   - `status`         -> DocumentStatus (default 'final')
     *   - `confidentiality_level` -> ConfidentialityLevel (default 'normal')
     *   - `ocr_status`     -> OcrStatus (default 'pending')
     *
     * Búsqueda:
     *   - GIN tsvector('spanish') sobre title + ocr_text para Fase 8.
     */
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->foreignId('case_id')->nullable()->constrained('cases')->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('clients')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();

            $table->string('title', 255);
            $table->string('original_filename', 255);

            $table->string('storage_disk', 40)->default('local_private');
            $table->string('storage_path', 500);

            $table->string('mime_type', 120);
            $table->bigInteger('size_bytes');
            $table->string('checksum', 64); // sha256 en hex

            $table->string('document_type', 40);
            $table->string('status', 40)->default('final');
            $table->string('confidentiality_level', 40)->default('normal');

            $table->date('document_date')->nullable();

            $table->string('ocr_status', 40)->default('pending');
            $table->text('ocr_text')->nullable();

            $table->unsignedInteger('current_version')->default(1);

            // Metadatos variables: tipo sugerido por IA, fechas extraídas,
            // partes detectadas, confianza, etc. JSON justificado por
            // variabilidad real entre tipos documentales.
            $table->jsonb('metadata')->nullable();

            $table->softDeletesTz();
            $table->timestampsTz();

            $table->index('case_id');
            $table->index('client_id');
            $table->index('document_type');
            $table->index('confidentiality_level');
            $table->index('ocr_status');

            // Listado típico: documentos de un expediente filtrados por tipo.
            $table->index(['case_id', 'document_type'], 'documents_case_type_idx');

            // Timeline: documentos de un expediente ordenados por fecha
            // documental descendente.
            $table->index(['case_id', 'document_date'], 'documents_case_date_idx');
        });

        // Índice GIN tsvector para búsqueda textual en español sobre título
        // y texto OCR (Fase 8 — buscador global).
        DB::statement(<<<'SQL'
            CREATE INDEX documents_search_idx
            ON documents
            USING GIN (
                to_tsvector(
                    'spanish',
                    coalesce(title, '') || ' ' || coalesce(ocr_text, '')
                )
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS documents_search_idx');
        Schema::dropIfExists('documents');
    }
};
