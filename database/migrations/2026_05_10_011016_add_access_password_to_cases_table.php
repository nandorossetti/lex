<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Añade `access_password_hash` a `cases` para los expedientes marcados como
 * `confidentiality_level = especialmente_protegido`.
 *
 * - `nullable`: solo los expedientes especialmente protegidos lo tienen.
 * - Sin índice: nunca se busca por hash, solo se compara con `Hash::check()`.
 * - String 255: `password_hash` de Laravel produce 60 chars (bcrypt) y
 *   futuras transiciones a argon2id caben holgadamente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            $table
                ->string('access_password_hash', 255)
                ->nullable()
                ->after('confidentiality_level');
        });
    }

    public function down(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            $table->dropColumn('access_password_hash');
        });
    }
};
