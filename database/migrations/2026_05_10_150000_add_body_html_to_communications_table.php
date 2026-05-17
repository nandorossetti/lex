<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `body_html` permite preservar el cuerpo HTML de comunicaciones que
 * vienen de email cuando el remitente lo envía en formato HTML. El
 * timeline del expediente lo renderiza en un iframe sandbox y, si no
 * existe, cae al `summary` en texto plano.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('communications', function (Blueprint $table) {
            $table->text('body_html')->nullable()->after('summary');
        });
    }

    public function down(): void
    {
        Schema::table('communications', function (Blueprint $table) {
            $table->dropColumn('body_html');
        });
    }
};
