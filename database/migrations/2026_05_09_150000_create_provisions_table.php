<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla `provisions` (Fase 7 — CLAUDE.md sec. 7.13).
     *
     * Provisiones de fondos solicitadas y recibidas por expediente.
     * Importes en decimal(12,2) — NUNCA float (ADR-0011).
     *
     * Borrado:
     *  - `case_id`/`client_id`/`created_by` restrictOnDelete: nunca se borra
     *    un caso, cliente o usuario con movimientos económicos asociados.
     *  - `document_id` nullOnDelete: el justificante puede eliminarse, pero
     *    la provisión persiste.
     *  - softDeletes activado para anulación reversible.
     */
    public function up(): void
    {
        Schema::create('provisions', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->foreignId('case_id')->constrained('cases')->restrictOnDelete();
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();

            $table->decimal('requested_amount', 12, 2);
            $table->decimal('received_amount', 12, 2)->default(0);

            $table->date('requested_at');
            $table->date('received_at')->nullable();

            $table->string('concept', 255);
            $table->string('status', 40)->default('solicitada');
            $table->string('payment_method', 40)->nullable();

            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();

            $table->text('notes')->nullable();

            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();

            $table->softDeletesTz();
            $table->timestampsTz();

            $table->index('case_id');
            $table->index(['case_id', 'status']);
            $table->index('client_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provisions');
    }
};
