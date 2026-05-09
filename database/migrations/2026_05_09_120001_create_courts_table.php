<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla `courts` (Fase 3). Fuente de verdad: CLAUDE.md sección 7.6.
     *
     * Catálogo de juzgados/tribunales. `type` y `jurisdiction` son strings libres
     * en BD; el enum de aplicación lo definirá Ola 2 del backend specialist:
     *   - type: ts, an, tsj, audiencia_provincial, juzgado_instancia,
     *           juzgado_instruccion, juzgado_social, juzgado_mercantil,
     *           juzgado_familia, juzgado_paz, otro.
     *   - jurisdiction: civil, penal, contencioso, social, mercantil, militar, otra.
     *
     * Borrado: los procedimientos referencian `court_id` con restrictOnDelete
     * (Migración F) para impedir eliminar un juzgado con procedimientos abiertos.
     */
    public function up(): void
    {
        Schema::create('courts', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->string('name', 200);
            $table->string('type', 60);
            $table->string('jurisdiction', 40);
            $table->string('city', 120);
            $table->string('judicial_district', 120)->nullable();

            $table->text('address')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 255)->nullable();
            $table->text('notes')->nullable();

            $table->timestampsTz();

            $table->index(['jurisdiction', 'city'], 'courts_jurisdiction_city_idx');
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courts');
    }
};
