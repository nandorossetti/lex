<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla auxiliar `invoice_number_sequences` (Fase 7).
     *
     * Genera el correlativo anual `F{YYYY}/{NNNN}` de `invoices.invoice_number`
     * con `SELECT ... FOR UPDATE` por (series, year). Mismo patrón que
     * `case_number_sequences`. PK compuesta — sin id ni timestamps.
     */
    public function up(): void
    {
        Schema::create('invoice_number_sequences', function (Blueprint $table) {
            $table->string('series', 10);
            $table->smallInteger('year');
            $table->integer('last_value')->default(0);

            $table->primary(['series', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_number_sequences');
    }
};
