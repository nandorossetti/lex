<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla `client_contacts` (Fase 2). Fuente de verdad: CLAUDE.md sección 7.3.
     *
     * - Cascade on delete: cuando se borra el cliente sus contactos también se eliminan.
     *   La trazabilidad histórica se garantiza vía `audit_logs`, no aquí.
     * - `is_primary` admite como máximo un contacto principal por cliente.
     */
    public function up(): void
    {
        Schema::create('client_contacts', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();

            $table->string('name');
            $table->string('role', 60)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('fax', 40)->nullable();
            $table->text('address')->nullable();
            $table->string('company')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->text('notes')->nullable();

            $table->timestampsTz();

            $table->index('client_id');
            $table->index('email');
            $table->index('phone');
        });

        // Como máximo un contacto principal por cliente: índice único parcial.
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX client_contacts_one_primary
            ON client_contacts (client_id)
            WHERE is_primary = TRUE
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS client_contacts_one_primary');
        Schema::dropIfExists('client_contacts');
    }
};
