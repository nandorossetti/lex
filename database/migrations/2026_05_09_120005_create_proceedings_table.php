<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla `proceedings` (Fase 3). Fuente de verdad: CLAUDE.md sección 7.7.
     *
     * Un expediente puede albergar varios procedimientos judiciales (ordinario,
     * recurso, ejecución…). `procedure_type` es texto libre (p.ej. "Procedimiento
     * ordinario", "Juicio verbal", "Diligencias previas"). `phase` y `status`
     * mapean a enums de aplicación que llegarán en Ola 2.
     *
     * Borrado:
     *   - `case_id` cascadeOnDelete: el procedimiento muere con el expediente.
     *   - `court_id` restrictOnDelete: no se puede borrar un juzgado con
     *     procedimientos vivos.
     */
    public function up(): void
    {
        Schema::create('proceedings', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->foreignId('case_id')->constrained('cases')->cascadeOnDelete();
            $table->foreignId('court_id')->nullable()->constrained('courts')->restrictOnDelete();

            $table->string('jurisdiction', 40)->nullable();
            $table->string('procedure_type', 120)->nullable();
            $table->string('procedure_number', 60)->nullable();
            $table->string('diligences_number', 60)->nullable();
            $table->string('autos_number', 60)->nullable();

            $table->string('phase', 40)->nullable();
            $table->string('status', 40)->nullable();

            $table->date('admission_date')->nullable();
            $table->date('trial_date')->nullable();
            $table->date('judgment_date')->nullable();
            $table->text('judgment_result')->nullable();
            $table->date('appeal_deadline')->nullable();

            $table->boolean('apud_acta_required')->default(false);
            $table->string('apud_acta_status', 40)->nullable();

            $table->text('notes')->nullable();

            $table->timestampsTz();

            $table->index('case_id');
            $table->index('court_id');
            $table->index('trial_date');
            $table->index('judgment_date');

            // Búsqueda típica: localizar procedimiento por nº de autos en un juzgado.
            $table->index(['autos_number', 'court_id'], 'proceedings_autos_court_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proceedings');
    }
};
