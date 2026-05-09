<?php

namespace App\Services\Finance;

/**
 * DTO inmutable con el resultado de `InvoiceTotalsCalculator`.
 *
 * Todos los importes son strings decimales con dos posiciones (formato
 * "1234.50"). Las líneas devuelven `line_total` ya recalculado en backend
 * (qty * unit_price) — el cliente NO debe enviarlo, lo decide el servidor.
 *
 * @phpstan-type LineRow array{
 *   description: string,
 *   quantity: string,
 *   unit_price: string,
 *   tax_rate: string,
 *   withholding_rate: string,
 *   line_total: string,
 * }
 */
final class InvoiceTotalsResult
{
    public function __construct(
        public readonly string $base,
        public readonly string $vat,
        public readonly string $withholding,
        public readonly string $total,
        /** @var list<LineRow> */
        public readonly array $lines,
    ) {}

    /**
     * @return array{
     *   base: string, vat: string, withholding: string, total: string,
     *   lines: list<LineRow>,
     * }
     */
    public function toArray(): array
    {
        return [
            'base' => $this->base,
            'vat' => $this->vat,
            'withholding' => $this->withholding,
            'total' => $this->total,
            'lines' => $this->lines,
        ];
    }
}
