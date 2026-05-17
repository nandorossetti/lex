<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `is_unread` refleja el flag `\Seen` del servidor IMAP. Permite a la
 * bandeja interna mostrar en negrita los mensajes que el usuario aún
 * no ha leído en su cuenta remota — comportamiento esperado en
 * cualquier cliente de correo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_messages', function (Blueprint $table) {
            $table->boolean('is_unread')->default(true);
            $table->index('is_unread');
        });
    }

    public function down(): void
    {
        Schema::table('email_messages', function (Blueprint $table) {
            $table->dropIndex(['is_unread']);
            $table->dropColumn('is_unread');
        });
    }
};
