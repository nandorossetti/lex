<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla auxiliar `case_number_sequences` (Fase 3).
     *
     * Genera el correlativo anual `YYYY-NNNN` de `cases.number` con un
     * `SELECT ... FOR UPDATE` por año (concurrencia segura). El backend specialist
     * implementará una Action que:
     *   1) abra transacción,
     *   2) `SELECT last_value FROM case_number_sequences WHERE year = ? FOR UPDATE`,
     *   3) si no existe, INSERT inicial,
     *   4) UPDATE last_value = last_value + 1,
     *   5) componga "YYYY-NNNN" con padding a 4.
     *
     * No lleva `id` ni timestamps por diseño: la PK es el año.
     */
    public function up(): void
    {
        Schema::create('case_number_sequences', function (Blueprint $table) {
            $table->smallInteger('year')->primary();
            $table->integer('last_value')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('case_number_sequences');
    }
};
