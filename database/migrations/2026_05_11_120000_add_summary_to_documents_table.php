<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Resumen ejecutivo del documento (2-4 frases redactadas por el
 * analyzer IA o editadas por el usuario). Es texto plano editable —
 * complementa `ocr_text` (transcripción literal) y `metadata.summary`
 * (snapshot inmutable de lo que dijo Claude la última vez).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->text('summary')->nullable()->after('ocr_text');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('summary');
        });
    }
};
