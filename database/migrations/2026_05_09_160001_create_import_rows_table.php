<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla `import_rows` (Fase 9 — CLAUDE.md sec. 7.20).
     *
     * Detalle por fila del CSV: datos crudos, normalizados, errores y
     * referencia (polymorphic-light) a la entidad creada cuando la fila se
     * ejecuta. La idempotencia del execute depende de `(import_id, row_number)`
     * único: re-ejecutar el job NO crea filas duplicadas.
     */
    public function up(): void
    {
        Schema::create('import_rows', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->foreignId('import_id')->constrained('imports')->cascadeOnDelete();
            $table->unsignedInteger('row_number');

            $table->string('status', 40)->default('pending');

            $table->jsonb('raw_data');
            $table->jsonb('normalized_data')->nullable();
            $table->jsonb('errors')->nullable();

            $table->string('created_entity_type', 120)->nullable();
            $table->unsignedBigInteger('created_entity_id')->nullable();

            $table->timestampsTz();

            $table->unique(['import_id', 'row_number'], 'import_rows_unique_idx');
            $table->index(['import_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_rows');
    }
};
