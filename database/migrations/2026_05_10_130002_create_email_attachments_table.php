<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adjuntos de los emails sincronizados.
 *
 * Al sincronizar solo guardamos METADATOS (filename, mime, size). El
 * binario se descarga a `local_private` cuando el usuario vincula el
 * email a un expediente. Si el usuario marca "promocionar al gestor
 * documental" durante la vinculación, también creamos un `Document` y
 * referenciamos el mismo storage_path (sin duplicar binarios).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_attachments', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->foreignId('email_message_id')
                ->constrained('email_messages')
                ->cascadeOnDelete();

            $table->foreignId('document_id')
                ->nullable()
                ->constrained('documents')
                ->nullOnDelete();

            $table->string('filename', 500);
            $table->string('mime_type', 120)->default('application/octet-stream');
            $table->unsignedBigInteger('size_bytes')->default(0);

            $table->string('content_id', 255)->nullable();
            $table->boolean('is_inline')->default(false);

            // Solo se rellenan al vincular el email — si nunca se
            // descarga, los binarios no llegan a disco.
            $table->string('storage_disk', 40)->nullable();
            $table->string('storage_path', 500)->nullable();
            $table->string('checksum', 64)->nullable();

            $table->timestampsTz();

            $table->index('email_message_id');
            $table->index('document_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_attachments');
    }
};
