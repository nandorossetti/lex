<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fase 3 — deuda heredada de Fase 2.
     *
     * Los expedientes (`cases`) heredarán por defecto la confidencialidad de su
     * cliente principal. Para que esa herencia sea trivial, el cliente expone aquí
     * un nivel de confidencialidad por defecto (string libre por ahora; el enum
     * de aplicación `ConfidentialityLevel` lo define el backend specialist en
     * Ola 2). Nullable porque clientes existentes (Fase 2) no tienen valor.
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('default_confidentiality_level', 40)->nullable()->after('preferred_contact_channel');
            $table->index('default_confidentiality_level');
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropIndex(['default_confidentiality_level']);
            $table->dropColumn('default_confidentiality_level');
        });
    }
};
