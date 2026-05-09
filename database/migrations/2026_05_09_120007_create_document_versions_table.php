<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla `document_versions` (Fase 4). Fuente de verdad: CLAUDE.md sección 7.9.
     *
     * Append-only por diseño. Cada subida nueva crea una nueva fila con
     * `version` = `documents.current_version + 1`. No existe `updated_at`
     * porque las versiones nunca se modifican: para cambiar el contenido se
     * sube una versión nueva.
     *
     * Borrado:
     *   - `document_id` cascadeOnDelete: las versiones mueren con el documento.
     *   - `uploaded_by` restrictOnDelete: preserva la trazabilidad de la
     *     subida (mismo criterio que en `documents`).
     *
     * Constraint:
     *   - único compuesto `(document_id, version)`: garantiza que no haya
     *     duplicados de versión por documento.
     */
    public function up(): void
    {
        Schema::create('document_versions', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->unsignedInteger('version');

            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();

            $table->string('storage_disk', 40);
            $table->string('storage_path', 500);

            $table->string('mime_type', 120);
            $table->bigInteger('size_bytes');
            $table->string('checksum', 64); // sha256 en hex

            $table->text('change_note')->nullable();

            $table->timestampTz('created_at')->useCurrent();
            // Sin updated_at: versionado append-only.

            $table->unique(['document_id', 'version'], 'document_versions_doc_version_unique');
            $table->index('document_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_versions');
    }
};
