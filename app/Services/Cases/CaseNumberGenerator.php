<?php

namespace App\Services\Cases;

use Illuminate\Support\Facades\DB;

/**
 * Generador transaccional del correlativo anual `YYYY-NNNN` (`cases.number`).
 *
 * Usa `SELECT ... FOR UPDATE` por año (PostgreSQL) sobre `case_number_sequences`
 * para serializar la asignación: dos transacciones simultáneas no obtienen
 * el mismo número. Si la fila del año no existe, se crea con `last_value=1`.
 */
class CaseNumberGenerator
{
    /**
     * Devuelve el siguiente número para el año dado (por defecto, año actual).
     *
     * Debe invocarse dentro de una transacción de la operación que crea el
     * expediente para que el bloqueo sobreviva al INSERT.
     */
    public function next(?int $year = null): string
    {
        $year = $year ?? (int) now()->format('Y');

        return DB::transaction(function () use ($year) {
            $row = DB::selectOne(
                'SELECT last_value FROM case_number_sequences WHERE year = ? FOR UPDATE',
                [$year],
            );

            if ($row !== null) {
                $next = ((int) $row->last_value) + 1;
                DB::update(
                    'UPDATE case_number_sequences SET last_value = ? WHERE year = ?',
                    [$next, $year],
                );
            } else {
                $next = 1;
                DB::insert(
                    'INSERT INTO case_number_sequences (year, last_value) VALUES (?, ?)',
                    [$year, $next],
                );
            }

            return sprintf('%04d-%04d', $year, $next);
        });
    }
}
