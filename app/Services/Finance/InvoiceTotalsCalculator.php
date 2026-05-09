<?php

namespace App\Services\Finance;

use App\Support\Money;

/**
 * Calculadora de totales de factura (Fase 7 — ADR-0011).
 *
 * Recibe líneas crudas con qty/unit_price/tax_rate/withholding_rate y
 * devuelve totales agregados (base, IVA, retención, total) usando bcmath
 * con escala 4 internamente y redondeo final a 2.
 *
 * Reglas:
 *  - El cliente NUNCA envía totales; los calcula el backend.
 *  - line_total = qty * unit_price.
 *  - line_vat = line_total * tax_rate / 100.
 *  - line_withholding = line_total * withholding_rate / 100.
 *  - base = sum(line_total), vat = sum(line_vat), with = sum(line_with).
 *  - total = (base + vat) - withholding.
 *  - Todo se redondea a 2 SOLO al construir el resultado final.
 */
class InvoiceTotalsCalculator
{
    /**
     * @param  list<array{
     *   description?: string,
     *   quantity: string|int|float,
     *   unit_price: string|int|float,
     *   tax_rate?: string|int|float,
     *   withholding_rate?: string|int|float,
     * }>  $lines
     */
    public function calculate(array $lines): InvoiceTotalsResult
    {
        $base = '0';
        $vat = '0';
        $withholding = '0';

        $resolvedLines = [];

        foreach ($lines as $row) {
            $qty = Money::normalize($row['quantity'] ?? 0, Money::SCALE_INTERNAL);
            $unitPrice = Money::normalize($row['unit_price'] ?? 0, Money::SCALE_INTERNAL);
            $taxRate = Money::normalize($row['tax_rate'] ?? 0, Money::SCALE_INTERNAL);
            $withRate = Money::normalize($row['withholding_rate'] ?? 0, Money::SCALE_INTERNAL);

            $lineTotal = Money::mul($qty, $unitPrice, Money::SCALE_INTERNAL);
            $lineVat = Money::div(
                Money::mul($lineTotal, $taxRate, Money::SCALE_INTERNAL),
                '100',
                Money::SCALE_INTERNAL,
            );
            $lineWith = Money::div(
                Money::mul($lineTotal, $withRate, Money::SCALE_INTERNAL),
                '100',
                Money::SCALE_INTERNAL,
            );

            $base = Money::add($base, $lineTotal, Money::SCALE_INTERNAL);
            $vat = Money::add($vat, $lineVat, Money::SCALE_INTERNAL);
            $withholding = Money::add($withholding, $lineWith, Money::SCALE_INTERNAL);

            $resolvedLines[] = [
                'description' => isset($row['description']) ? (string) $row['description'] : '',
                'quantity' => Money::normalize($qty, Money::SCALE_PERSIST),
                'unit_price' => Money::normalize($unitPrice, Money::SCALE_PERSIST),
                'tax_rate' => Money::normalize($taxRate, Money::SCALE_PERSIST),
                'withholding_rate' => Money::normalize($withRate, Money::SCALE_PERSIST),
                'line_total' => Money::normalize($lineTotal, Money::SCALE_PERSIST),
            ];
        }

        $baseR = Money::normalize($base, Money::SCALE_PERSIST);
        $vatR = Money::normalize($vat, Money::SCALE_PERSIST);
        $withR = Money::normalize($withholding, Money::SCALE_PERSIST);
        // total = (base + vat) - withholding, redondeado a 2.
        $total = Money::sub(
            Money::add($baseR, $vatR, Money::SCALE_INTERNAL),
            $withR,
            Money::SCALE_INTERNAL,
        );
        $totalR = Money::normalize($total, Money::SCALE_PERSIST);

        return new InvoiceTotalsResult($baseR, $vatR, $withR, $totalR, $resolvedLines);
    }
}
