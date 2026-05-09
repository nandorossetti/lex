<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla `clients` (Fase 2). Fuente de verdad: CLAUDE.md sección 7.2.
     *
     * - `type` mapeará al enum de aplicación ClientType
     *   (persona_fisica, persona_juridica, autonomo, comunidad_propietarios, administracion, otro).
     * - `fiscal_address` y `notification_address` se modelan como jsonb para
     *   soportar variaciones (calle, portal, escalera, piso, puerta, CP, ciudad,
     *   provincia, país) sin sobre-normalizar el MVP.
     * - `created_by` / `updated_by` se preservan con nullOnDelete: si el usuario
     *   se borra el cliente debe sobrevivir.
     * - Soft deletes activados: el archivado lógico no sustituye a la auditoría.
     */
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->string('type', 40);

            $table->string('name')->nullable();
            $table->string('surname')->nullable();
            $table->string('business_name')->nullable();

            $table->string('document_type', 20)->nullable();
            $table->string('document_number', 40)->nullable();

            $table->date('birth_date')->nullable();
            $table->string('nationality', 60)->nullable();
            $table->string('marital_status', 40)->nullable();
            $table->string('profession')->nullable();

            $table->jsonb('fiscal_address')->nullable();
            $table->jsonb('notification_address')->nullable();

            $table->string('preferred_contact_channel', 20)->nullable();
            $table->timestampTz('data_protection_notice_delivered_at')->nullable();

            $table->text('notes')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();

            $table->softDeletesTz();
            $table->timestampsTz();

            $table->index('type');
            $table->index('surname');
            $table->index('business_name');
            $table->index('created_at');
        });

        // Único parcial: un mismo (document_type, document_number) no puede repetirse
        // entre clientes activos y con documento informado. Permite varios clientes
        // sin documento (NULL) y no entra en conflicto con registros soft-deleted.
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX clients_document_unique
            ON clients (document_type, document_number)
            WHERE document_number IS NOT NULL AND deleted_at IS NULL
        SQL);

        // Índice GIN tsvector para búsqueda textual en español sobre nombre,
        // apellidos y razón social. Se usará desde el buscador global (Fase 8)
        // y desde la detección de duplicados por similitud (Fase 2).
        DB::statement(<<<'SQL'
            CREATE INDEX clients_search_idx
            ON clients
            USING GIN (
                to_tsvector(
                    'spanish',
                    coalesce(name, '') || ' ' ||
                    coalesce(surname, '') || ' ' ||
                    coalesce(business_name, '')
                )
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS clients_search_idx');
        DB::statement('DROP INDEX IF EXISTS clients_document_unique');
        Schema::dropIfExists('clients');
    }
};
