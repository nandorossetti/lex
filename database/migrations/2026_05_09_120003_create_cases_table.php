<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla `cases` (Fase 3). Fuente de verdad: CLAUDE.md sección 7.4.
     *
     * El modelo Eloquent será `LegalCase` con `protected $table = 'cases'`
     * (`case` es palabra reservada de PHP). Strings libres en BD para
     * `legal_area`, `status`, `priority`, `confidentiality_level`,
     * `migration_review_status`; los enums de aplicación se definen en Ola 2.
     *
     * Borrado:
     *   - `client_id` restrictOnDelete: no se puede borrar un cliente con
     *     expedientes vivos.
     *   - `responsible_user_id`, `created_by`, `updated_by` nullOnDelete: el
     *     expediente sobrevive aunque el usuario desaparezca.
     *   - `softDeletes` activado: el archivado lógico no sustituye a la
     *     auditoría (que vive en `audit_logs`).
     *
     * Búsqueda:
     *   - GIN tsvector('spanish') sobre number+legacy_number+title+subject
     *     para el buscador global de Fase 8.
     */
    public function up(): void
    {
        Schema::create('cases', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->string('number', 20)->unique();
            $table->string('legacy_number', 40)->nullable();

            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('title', 255);
            $table->string('subject', 255)->nullable();
            $table->text('description')->nullable();

            $table->string('legal_area', 40);
            $table->string('status', 40);
            $table->string('priority', 20)->default('normal');
            $table->string('confidentiality_level', 40)->default('normal');

            $table->date('opened_at');
            $table->date('closed_at')->nullable();
            $table->timestampTz('archived_at')->nullable();

            $table->string('migration_review_status', 40)->nullable();

            $table->text('notes')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();

            $table->softDeletesTz();
            $table->timestampsTz();

            $table->index('legacy_number');
            $table->index('client_id');
            $table->index('responsible_user_id');
            $table->index('status');
            $table->index('legal_area');
            $table->index('opened_at');
            $table->index('archived_at');

            // Listado típico: filtrar por estado y ordenar por apertura.
            $table->index(['status', 'opened_at'], 'cases_status_opened_at_idx');
        });

        // Índice GIN tsvector para búsqueda textual en español sobre
        // número, número legado, título y asunto (Fase 8 — buscador global).
        DB::statement(<<<'SQL'
            CREATE INDEX cases_search_idx
            ON cases
            USING GIN (
                to_tsvector(
                    'spanish',
                    coalesce(number, '') || ' ' ||
                    coalesce(legacy_number, '') || ' ' ||
                    coalesce(title, '') || ' ' ||
                    coalesce(subject, '')
                )
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS cases_search_idx');
        Schema::dropIfExists('cases');
    }
};
