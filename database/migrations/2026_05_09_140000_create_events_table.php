<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla `events` (Fase 6 — CLAUDE.md sec. 7.11).
     *
     * Eventos de agenda: juicios, vistas, reuniones, llamadas, vencimientos,
     * plazos procesales y recordatorios. `case_id` y `user_id` son nullables
     * porque puede haber eventos personales sin caso y eventos de caso sin
     * responsable concreto.
     *
     * Borrado:
     *   - `case_id` cascadeOnDelete: el evento muere con el caso.
     *   - `user_id` nullOnDelete: si se elimina al responsable se conserva el
     *     evento huérfano para no perder agenda histórica.
     *   - `created_by` restrictOnDelete: el creador queda preservado para
     *     trazabilidad.
     *   - softDeletes activado.
     *
     * `reminder_policy` JSON ejemplo: {"days_before": [30, 7, 1, 0]}
     */
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->foreignId('case_id')->nullable()->constrained('cases')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('type', 40);
            $table->string('title', 255);
            $table->text('description')->nullable();

            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at')->nullable();

            $table->string('location', 255)->nullable();
            $table->string('meeting_url', 500)->nullable();

            $table->string('status', 40)->default('programado');

            $table->jsonb('reminder_policy')->nullable();

            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();

            $table->softDeletesTz();
            $table->timestampsTz();

            $table->index('case_id');
            $table->index('user_id');
            $table->index('starts_at');
            $table->index(['starts_at', 'status']);
            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
