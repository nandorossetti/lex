<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cuentas IMAP por usuario.
 *
 * Cada usuario puede vincular una o varias cuentas (Gmail con app
 * password, Outlook IMAP, hosting estándar). La contraseña vive
 * cifrada en `imap_password_encrypted` mediante el cast `encrypted`
 * de Laravel — nunca debe leerse en plain.
 *
 * `last_synced_uid` se usa para sincronizar incrementalmente y evitar
 * traer headers ya conocidos. `last_synced_at` documenta la última
 * conexión exitosa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_accounts', function (Blueprint $table) {
            $table->bigIncrements('id');

            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            $table->string('label', 100);
            $table->string('email', 255);

            $table->string('imap_host', 200);
            $table->unsignedSmallInteger('imap_port')->default(993);
            $table->string('imap_encryption', 10)->default('ssl');
            $table->string('imap_username', 255);

            // Cifrado en BBDD vía cast `encrypted` del modelo. NUNCA tocar
            // este campo en raw SQL para inserciones/lecturas.
            $table->text('imap_password_encrypted');

            $table->boolean('is_active')->default(true);

            $table->dateTimeTz('last_synced_at')->nullable();
            $table->unsignedInteger('last_synced_uid')->nullable();
            $table->string('last_sync_error', 500)->nullable();

            $table->softDeletesTz();
            $table->timestampsTz();

            $table->index('user_id');
            $table->unique(['user_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_accounts');
    }
};
