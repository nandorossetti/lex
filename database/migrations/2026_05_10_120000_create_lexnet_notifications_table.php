<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bandeja interna de notificaciones LexNET.
 *
 * El portal LexNET (Justicia / Abogacía) genera ZIPs estructurados con un
 * descriptor XML + acuse + escrito + anexos. El despacho descarga el ZIP
 * desde el portal con su certificado digital y lo importa aquí: el ERP
 * conserva metadatos, archivos y permite vincularlos a un expediente.
 *
 * Nada de esto sustituye al portal oficial — es bandeja interna del
 * despacho. La integración API directa queda fuera de MVP (CLAUDE.md
 * sec. 23).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lexnet_notifications', function (Blueprint $table) {
            $table->bigIncrements('id');

            // Identificador único proporcionado por el descriptor (campo
            // <Identificador>, <id>, etc.). Si el descriptor no aporta uno
            // generamos un hash determinístico para detectar duplicados.
            $table->string('external_id', 120)->unique();

            // Asociación opcional al expediente (se rellena cuando el
            // usuario vincula la notificación).
            $table->foreignId('case_id')->nullable()->constrained('cases')->nullOnDelete();
            $table->foreignId('court_id')->nullable()->constrained('courts')->nullOnDelete();

            $table->string('message_class', 30)->default('otros');
            $table->string('subject', 500)->nullable();

            // Datos del órgano y procedimiento — se conservan tal cual los
            // declara el descriptor para no perder información si más tarde
            // queremos reconciliar con tablas internas.
            $table->string('court_name', 255)->nullable();
            $table->string('court_code', 50)->nullable();
            $table->string('court_city', 120)->nullable();
            $table->string('procedure_number', 80)->nullable();
            $table->string('procedure_type', 120)->nullable();
            $table->string('nig', 60)->nullable();
            $table->string('jurisdiction', 60)->nullable();

            // Cronología.
            $table->dateTimeTz('issued_at')->nullable();
            $table->dateTimeTz('received_at')->nullable();
            $table->dateTimeTz('acknowledged_at')->nullable();

            $table->string('status', 30)->default('pendiente');

            // Trazabilidad operativa.
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('linked_by')->nullable()->constrained('users')->nullOnDelete();

            // Metadatos crudos del descriptor (lo que no encaja en columnas
            // se conserva aquí para análisis posterior y debugging).
            $table->jsonb('metadata')->nullable();
            $table->text('notes')->nullable();

            // Resumen del paquete original, útil para reimportes/integridad.
            $table->string('source_zip_filename', 255)->nullable();
            $table->string('source_zip_checksum', 64)->nullable();

            $table->softDeletesTz();
            $table->timestampsTz();

            $table->index('case_id');
            $table->index('court_id');
            $table->index('status');
            $table->index('message_class');
            $table->index('issued_at');
            $table->index('received_at');
            $table->index('uploaded_by');
        });

        Schema::create('lexnet_notification_files', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->foreignId('lexnet_notification_id')
                ->constrained('lexnet_notifications')
                ->cascadeOnDelete();

            // Documento promocionado al gestor documental cuando el usuario
            // vincula la notificación a un expediente.
            $table->foreignId('document_id')
                ->nullable()
                ->constrained('documents')
                ->nullOnDelete();

            $table->string('kind', 20)->default('otro');
            $table->string('original_filename', 500);

            $table->string('storage_disk', 40)->default('local_private');
            $table->string('storage_path', 500);

            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->string('checksum', 64);

            $table->jsonb('metadata')->nullable();

            $table->timestampsTz();

            $table->index('lexnet_notification_id');
            $table->index('document_id');
            $table->index('kind');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lexnet_notification_files');
        Schema::dropIfExists('lexnet_notifications');
    }
};
