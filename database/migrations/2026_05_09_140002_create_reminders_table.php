<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla `reminders` (Fase 6).
     *
     * Recordatorios polimórficos para eventos, tareas o procedimientos
     * (trial_date). Se procesan por job `DispatchDueRemindersJob` cada
     * 5 minutos. La unicidad compuesta evita duplicados cuando
     * `ReminderScheduler::syncFor()` se ejecuta concurrentemente.
     *
     * Sin Auditable: el padre (Event/Task/Proceeding) lleva la trazabilidad
     * y el volumen sería excesivo (un evento típico genera 6 recordatorios).
     */
    public function up(): void
    {
        Schema::create('reminders', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->string('remindable_type', 120);
            $table->unsignedBigInteger('remindable_id');

            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            $table->timestampTz('fires_at');

            $table->string('status', 20)->default('pending');
            $table->string('channel', 20)->default('database');

            $table->jsonb('payload')->nullable();
            $table->timestampTz('sent_at')->nullable();

            $table->timestampsTz();

            $table->index(['status', 'fires_at']);
            $table->index(['remindable_type', 'remindable_id']);
            $table->index('user_id');

            // Idempotencia del UPSERT: ReminderScheduler::syncFor() puede
            // ejecutarse 2 veces en concurrencia (listener + replay) y nunca
            // debe duplicar filas para el mismo destinatario y momento.
            $table->unique(
                ['remindable_type', 'remindable_id', 'user_id', 'fires_at', 'channel'],
                'reminders_unique_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminders');
    }
};
