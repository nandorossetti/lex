<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla `tasks` (Fase 6 — CLAUDE.md sec. 7.12).
     *
     * Tareas operativas con responsable, prioridad, estado y fecha límite.
     * `case_id` nullable porque pueden existir tareas administrativas sin
     * vinculación a expediente concreto.
     *
     * Borrado:
     *   - `case_id` cascadeOnDelete.
     *   - `assigned_to` y `created_by` restrictOnDelete: nunca se borra un
     *     usuario con tareas activas — se desactiva (is_active=false) para
     *     conservar trazabilidad.
     *   - softDeletes activado.
     */
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->foreignId('case_id')->nullable()->constrained('cases')->cascadeOnDelete();
            $table->foreignId('assigned_to')->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();

            $table->string('title', 255);
            $table->text('description')->nullable();

            $table->string('priority', 20)->default('normal');
            $table->string('status', 40)->default('pendiente');

            $table->timestampTz('due_at')->nullable();
            $table->timestampTz('completed_at')->nullable();

            $table->jsonb('checklist')->nullable();

            $table->softDeletesTz();
            $table->timestampsTz();

            $table->index('case_id');
            $table->index('assigned_to');
            $table->index(['status', 'due_at']);
            $table->index('due_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
