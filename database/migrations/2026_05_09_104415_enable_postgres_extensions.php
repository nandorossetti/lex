<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Habilita las extensiones de PostgreSQL necesarias para búsquedas
     * tolerantes a tildes (unaccent) y similitud de cadenas (pg_trgm),
     * imprescindibles para la detección de duplicados de clientes (Fase 2).
     */
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE EXTENSION IF NOT EXISTS unaccent');
    }

    /**
     * No se usa CASCADE en el DROP para evitar arrastrar índices o
     * dependencias creadas en otras tablas si la BD ya estuviese en uso.
     */
    public function down(): void
    {
        DB::statement('DROP EXTENSION IF EXISTS unaccent');
        DB::statement('DROP EXTENSION IF EXISTS pg_trgm');
    }
};
