<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla `payments` (Fase 7 — CLAUDE.md sec. 7.14).
     *
     * Pagos recibidos del cliente, por expediente o globales del cliente.
     * Importes decimal(12,2). Pueden vincularse a una factura concreta:
     * en ese caso, `(SUM(payments.amount) + amount) <= invoices.total_amount`
     * se valida en `StorePaymentRequest`.
     *
     * Borrado:
     *  - `client_id`/`created_by` restrictOnDelete (trazabilidad fiscal).
     *  - `case_id` nullable + restrictOnDelete.
     *  - `invoice_id` nullOnDelete: si una factura se borra (raro, solo en
     *    borradores), los pagos asociados quedan huérfanos pero conservados.
     *  - `received_by`/`document_id` nullOnDelete.
     *  - softDeletes activado para anulación reversible.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->foreignId('case_id')->nullable()->constrained('cases')->restrictOnDelete();
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();

            $table->decimal('amount', 12, 2);
            $table->date('paid_at');
            $table->string('concept', 255)->nullable();
            $table->string('payment_method', 40);
            $table->string('payer_name', 255)->nullable();

            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();

            $table->text('notes')->nullable();

            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();

            $table->softDeletesTz();
            $table->timestampsTz();

            $table->index('case_id');
            $table->index('client_id');
            $table->index('paid_at');
            $table->index('invoice_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
