<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla `imports` (Fase 9 — CLAUDE.md sec. 7.19).
     *
     * Cabecera de cada importación CSV/Excel: tipo, fichero, contadores y
     * estado. El procesado de filas vive en `import_rows`. El binario CSV se
     * guarda en disco privado `local_private` (mismo principio que documentos).
     *
     * Estados: uploaded → validating → validated → executing → completed | failed.
     * Las transiciones las maneja `ImportProcessor` y los jobs ValidateImportJob
     * y ExecuteImportJob.
     */
    public function up(): void
    {
        Schema::create('imports', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->string('type', 40);
            $table->string('filename', 255);

            $table->string('storage_disk', 40)->default('local_private');
            $table->string('storage_path', 500);

            $table->string('status', 40)->default('uploaded');

            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();

            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);

            $table->jsonb('metadata')->nullable();

            $table->softDeletesTz();
            $table->timestampsTz();

            $table->index('type');
            $table->index('status');
            $table->index('uploaded_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('imports');
    }
};
