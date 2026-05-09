<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla `expenses` (Fase 7 — CLAUDE.md sec. 7.15).
     *
     * Gastos imputados al expediente: honorarios internos, suplidos, tasas,
     * procurador, perito, desplazamiento, otro. Importes decimal(12,2).
     *
     * Borrado:
     *  - `case_id`/`created_by` restrictOnDelete por trazabilidad.
     *  - `document_id` nullOnDelete (justificante).
     *  - softDeletes activado.
     */
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->foreignId('case_id')->constrained('cases')->restrictOnDelete();

            $table->decimal('amount', 12, 2);
            $table->string('expense_type', 40);
            $table->date('expense_date');
            $table->string('concept', 255);
            $table->string('paid_to', 255)->nullable();

            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();

            $table->text('notes')->nullable();

            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();

            $table->softDeletesTz();
            $table->timestampsTz();

            $table->index('case_id');
            $table->index('expense_type');
            $table->index('expense_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
