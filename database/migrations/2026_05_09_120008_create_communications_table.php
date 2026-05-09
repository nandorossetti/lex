<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla `communications` (Fase 5 — CLAUDE.md sec. 7.10).
     *
     * Timeline digital de cada expediente: llamadas, emails, reuniones,
     * whatsapps, burofaxes, cartas, comparecencias y notas internas.
     *
     * Borrado:
     *   - `case_id` cascadeOnDelete: si el caso muere físicamente, sus
     *     comunicaciones también (los casos son softDeletes).
     *   - `user_id` restrictOnDelete: no se puede borrar un usuario con
     *     comunicaciones a su nombre — preserva trazabilidad.
     *   - `contact_id` nullOnDelete: si se borra el contacto, la comunicación
     *     queda huérfana del contacto pero no se pierde.
     *   - softDeletes activado: archivado lógico sin perder histórico.
     *
     * Búsqueda:
     *   - GIN tsvector('spanish') sobre subject + summary para Fase 8.
     */
    public function up(): void
    {
        Schema::create('communications', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->foreignId('case_id')->constrained('cases')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('client_contacts')->nullOnDelete();

            $table->string('type', 40);
            $table->string('direction', 20);
            $table->timestampTz('occurred_at');

            $table->string('subject', 255)->nullable();
            $table->text('summary')->nullable();
            $table->text('next_action')->nullable();

            $table->string('visibility', 40)->default('interna');

            $table->softDeletesTz();
            $table->timestampsTz();

            $table->index('case_id');
            $table->index(['case_id', 'occurred_at'], 'communications_case_timeline_idx');
            $table->index('user_id');
            $table->index('type');
            $table->index('visibility');
        });

        // Orden cronológico inverso para el timeline. PostgreSQL lo aprovecha
        // al hacer ORDER BY occurred_at DESC dentro de un caso.
        DB::statement('CREATE INDEX communications_case_occurred_desc_idx ON communications (case_id, occurred_at DESC)');

        // Búsqueda libre Fase 8 sobre subject + summary.
        DB::statement(<<<'SQL'
            CREATE INDEX communications_search_idx
            ON communications
            USING GIN (
                to_tsvector(
                    'spanish',
                    coalesce(subject, '') || ' ' || coalesce(summary, '')
                )
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS communications_search_idx');
        DB::statement('DROP INDEX IF EXISTS communications_case_occurred_desc_idx');
        Schema::dropIfExists('communications');
    }
};
