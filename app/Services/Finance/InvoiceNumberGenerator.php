<?php

namespace App\Services\Finance;

use Illuminate\Support\Facades\DB;

/**
 * Generador transaccional del correlativo `F{YYYY}/{NNNN}` para facturas.
 *
 * Mismo patrón que `CaseNumberGenerator`: `SELECT ... FOR UPDATE` por
 * (series, year) sobre `invoice_number_sequences` para serializar la
 * asignación. La serie por defecto se toma de `config('lex.invoices.series')`
 * y suele ser `F`.
 */
class InvoiceNumberGenerator
{
    public function next(?int $year = null, ?string $series = null): string
    {
        $year = $year ?? (int) now()->format('Y');
        $series = $series ?? (string) config('lex.invoices.series', 'F');

        return DB::transaction(function () use ($year, $series) {
            $row = DB::selectOne(
                'SELECT last_value FROM invoice_number_sequences WHERE series = ? AND year = ? FOR UPDATE',
                [$series, $year],
            );

            if ($row !== null) {
                $next = ((int) $row->last_value) + 1;
                DB::update(
                    'UPDATE invoice_number_sequences SET last_value = ? WHERE series = ? AND year = ?',
                    [$next, $series, $year],
                );
            } else {
                $next = 1;
                DB::insert(
                    'INSERT INTO invoice_number_sequences (series, year, last_value) VALUES (?, ?, ?)',
                    [$series, $year, $next],
                );
            }

            return sprintf('%s%d/%04d', $series, $year, $next);
        });
    }
}
