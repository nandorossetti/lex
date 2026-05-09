<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla `case_parties` (Fase 3). Fuente de verdad: CLAUDE.md sección 7.5.
     *
     * Cada parte/profesional vinculado a un expediente. `party_type` admite los
     * 18 roles del documento maestro (cliente, demandante, demandado, denunciante,
     * denunciado, investigado, testigo, perito, procurador_propio,
     * procurador_contrario, letrado_propio, letrado_contrario, representante_legal,
     * familiar, empresa_relacionada, aseguradora, administracion, otro).
     * El enum de aplicación se introducirá en Ola 2.
     *
     * Borrado:
     *   - `case_id` cascadeOnDelete: las partes mueren con el expediente.
     *   - `client_id` y `contact_id` nullOnDelete: si el contacto desaparece,
     *     la parte queda con su `name` libre.
     *   - `represented_party_id` self-ref con nullOnDelete: si se borra el
     *     representado, el representante queda sin vínculo pero sobrevive.
     *
     * Constraint funcional: como mucho una parte con `party_type='cliente'` por
     * expediente (índice único parcial).
     */
    public function up(): void
    {
        Schema::create('case_parties', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->foreignId('case_id')->constrained('cases')->cascadeOnDelete();
            $table->string('party_type', 40);
            $table->string('name', 200);

            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('client_contacts')->nullOnDelete();

            // Self-ref: parte que representa a otra (p.ej. procurador → demandante).
            $table->unsignedBigInteger('represented_party_id')->nullable();

            $table->string('document_type', 20)->nullable();
            $table->string('document_number', 40)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 255)->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();

            $table->timestampsTz();

            $table->foreign('represented_party_id')
                ->references('id')
                ->on('case_parties')
                ->nullOnDelete();

            $table->index('case_id');
            $table->index('party_type');
            $table->index('client_id');
            $table->index('contact_id');
        });

        // Solo UNA parte con party_type='cliente' por expediente.
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX case_parties_one_client
            ON case_parties (case_id)
            WHERE party_type = 'cliente'
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS case_parties_one_client');
        Schema::dropIfExists('case_parties');
    }
};
