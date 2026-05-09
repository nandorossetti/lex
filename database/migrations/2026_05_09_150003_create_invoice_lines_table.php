<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla `invoice_lines` (Fase 7 — CLAUDE.md sec. 7.17).
     *
     * Líneas de detalle de una factura. `line_total` se calcula en backend
     * (qty * unit_price) en bcmath con escala 4 y se persiste redondeado a
     * 2 decimales. IVA y retenciones se aplican por línea pero los totales
     * agregados (base/iva/withholding/total) se almacenan en la cabecera
     * `invoices`.
     *
     * Borrado:
     *  - `invoice_id` cascadeOnDelete: eliminar una factura borra sus líneas
     *    de forma natural (caso de borradores descartados).
     */
    public function up(): void
    {
        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();

            $table->string('description', 500);
            $table->decimal('quantity', 10, 2)->default(1);
            $table->decimal('unit_price', 12, 2);

            // Tasas en porcentaje (e.g. 21.00 == 21%); persistidas en
            // decimal(5,2) para soportar 19.00 con dos decimales y eventuales
            // ajustes (4.00, 10.00, 21.00 son las habituales en ES).
            $table->decimal('tax_rate', 5, 2)->default(21);
            $table->decimal('withholding_rate', 5, 2)->default(0);

            // Base de la línea (qty * unit_price), pre-IVA y pre-retención.
            $table->decimal('line_total', 12, 2);

            $table->timestampsTz();

            $table->index('invoice_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');
    }
};
