<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pivot `communication_attachments` (Fase 5).
     *
     * Vincula comunicaciones con documentos del expediente. Sin `updated_at`
     * porque la relación es inmutable: o existe (documento adjunto) o no.
     *
     * Restricción de integridad cross-case: la regla "el documento debe
     * pertenecer al mismo expediente que la comunicación" se valida en el
     * FormRequest (no en BD: requeriría un trigger o columna desnormalizada).
     */
    public function up(): void
    {
        Schema::create('communication_attachments', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->foreignId('communication_id')->constrained('communications')->cascadeOnDelete();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();

            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['communication_id', 'document_id'], 'communication_attachments_unique');
            $table->index('document_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('communication_attachments');
    }
};
