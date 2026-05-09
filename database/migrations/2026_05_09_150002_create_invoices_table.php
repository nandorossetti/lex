<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla `invoices` (Fase 7 — CLAUDE.md sec. 7.16).
     *
     * Factura básica del despacho. Cabecera; las líneas viven en
     * `invoice_lines`. Importes en decimal(12,2). El número se asigna SOLO al
     * emitir (no en borradores) y es UNIQUE: lo entrega
     * `InvoiceNumberGenerator` con la secuencia transaccional.
     *
     * Borrado:
     *  - `client_id`/`created_by` restrictOnDelete por trazabilidad fiscal.
     *  - `case_id` nullable + restrictOnDelete (las facturas pueden vincular
     *    al caso o ser globales del cliente; no se borra un caso con
     *    facturas).
     *  - `pdf_document_id` nullOnDelete: el PDF firmado externo puede
     *    desaparecer sin romper la cabecera.
     *  - softDeletes activado.
     */
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->foreignId('case_id')->nullable()->constrained('cases')->restrictOnDelete();
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();

            $table->string('invoice_number', 40)->unique()->nullable();
            $table->date('issued_at')->nullable();
            $table->string('status', 40)->default('borrador');

            $table->decimal('base_amount', 12, 2)->default(0);
            $table->decimal('vat_amount', 12, 2)->default(0);
            $table->decimal('withholding_amount', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);

            $table->foreignId('pdf_document_id')->nullable()->constrained('documents')->nullOnDelete();

            $table->text('notes')->nullable();

            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();

            $table->softDeletesTz();
            $table->timestampsTz();

            $table->index(['client_id', 'issued_at']);
            $table->index('status');
            $table->index('case_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
