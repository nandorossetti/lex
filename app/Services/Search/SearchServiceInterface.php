<?php

namespace App\Services\Search;

use App\Models\User;

/**
 * Contrato del buscador global (Fase 8 / CLAUDE.md sec. 13).
 *
 * Implementaciones (por ahora `PostgresFullTextSearch`) deben:
 *  - Filtrar por permisos del usuario ANTES de devolver. Si el usuario no
 *    podría ver una entidad al hacer click después, no debe aparecer aquí.
 *  - Aplicar la cláusula de confidencialidad: muy_confidencial+ exige
 *    `cases.viewSensitive` (idéntica regla que `CasePolicy`).
 *  - No incluir PII innecesaria en la salida (sec. 12 minimización).
 */
interface SearchServiceInterface
{
    /**
     * Busca el término libre por todas las categorías y devuelve hasta `$limit`
     * resultados por categoría, todos visibles para `$user`.
     */
    public function search(string $query, User $user, int $limit = 20): SearchResults;
}
