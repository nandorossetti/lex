<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bandeja interna de emails importados desde IMAP.
 *
 * Sólo se almacenan METADATOS al sincronizar (asunto, remitente,
 * fecha, preview y referencias IMAP). El cuerpo y los adjuntos se
 * descargan a demanda al vincular el email a un expediente, momento
 * en que se materializan en `email_attachments` y, si el usuario lo
 * elige, se promocionan al gestor documental.
 *
 * Identidad lógica: (email_account_id, message_id_header) si está;
 * fallback a (email_account_id, imap_uid). El UID IMAP cambia si la
 * uidvalidity de la carpeta cambia, por eso preferimos el header
 * `Message-Id` cuando está disponible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_messages', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->foreignId('email_account_id')
                ->constrained('email_accounts')
                ->cascadeOnDelete();

            // Identidad estable del mensaje a través de re-syncs.
            $table->string('message_id_header', 500)->nullable();
            $table->unsignedInteger('imap_uid');
            $table->unsignedInteger('uid_validity')->nullable();

            $table->string('subject', 1000)->nullable();
            $table->string('from_email', 255)->nullable();
            $table->string('from_name', 255)->nullable();

            $table->jsonb('to_addresses')->nullable();
            $table->jsonb('cc_addresses')->nullable();

            $table->dateTimeTz('sent_at')->nullable();
            $table->dateTimeTz('received_at')->nullable();

            $table->text('body_preview')->nullable();
            $table->boolean('has_attachments')->default(false);
            $table->unsignedSmallInteger('attachments_count')->default(0);

            $table->string('status', 20)->default('pendiente');

            // Vinculación a expediente.
            $table->foreignId('case_id')
                ->nullable()
                ->constrained('cases')
                ->nullOnDelete();

            $table->foreignId('communication_id')
                ->nullable()
                ->constrained('communications')
                ->nullOnDelete();

            $table->foreignId('linked_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->dateTimeTz('linked_at')->nullable();

            $table->jsonb('raw_headers')->nullable();

            $table->softDeletesTz();
            $table->timestampsTz();

            $table->index(['email_account_id', 'received_at']);
            $table->index(['email_account_id', 'imap_uid']);
            $table->unique(['email_account_id', 'message_id_header']);
            $table->index('status');
            $table->index('case_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_messages');
    }
};
