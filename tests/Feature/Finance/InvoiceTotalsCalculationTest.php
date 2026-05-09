<?php

namespace Tests\Feature\Finance;

use App\Services\Finance\InvoiceTotalsCalculator;
use Tests\TestCase;

/**
 * Tests de cálculo de totales de factura (Fase 7 — ADR-0011).
 *
 * Verifican precisión decimal, manejo de IVA (0/4/10/21) y retenciones
 * (0/7/15/19), y agregación correcta cuando hay múltiples líneas con
 * tipos distintos.
 */
class InvoiceTotalsCalculationTest extends TestCase
{
    private function calc(): InvoiceTotalsCalculator
    {
        return app(InvoiceTotalsCalculator::class);
    }

    public function test_simple_line_with_iva_and_withholding(): void
    {
        // qty=2, unit=100, IVA 21%, retención 15%
        // line_total = 200, vat = 42, with = 30, total = 200 + 42 - 30 = 212
        $result = $this->calc()->calculate([
            ['quantity' => 2, 'unit_price' => 100, 'tax_rate' => 21, 'withholding_rate' => 15, 'description' => 'Honorarios'],
        ]);

        self::assertSame('200.00', $result->base);
        self::assertSame('42.00', $result->vat);
        self::assertSame('30.00', $result->withholding);
        self::assertSame('212.00', $result->total);
    }

    public function test_line_with_no_tax_no_withholding(): void
    {
        // Suplido a coste: qty=1, unit=150, IVA 0%, retención 0%
        $result = $this->calc()->calculate([
            ['quantity' => 1, 'unit_price' => 150, 'tax_rate' => 0, 'withholding_rate' => 0],
        ]);

        self::assertSame('150.00', $result->base);
        self::assertSame('0.00', $result->vat);
        self::assertSame('0.00', $result->withholding);
        self::assertSame('150.00', $result->total);
    }

    public function test_multiple_lines_with_mixed_tax_rates(): void
    {
        // L1: qty=1, unit=1000, IVA 21%
        // L2: qty=2, unit=50,   IVA 10%   (libros / servicios reducidos)
        // L3: qty=1, unit=200,  IVA  4%   (alimentos / superreducido)
        // base = 1000 + 100 + 200 = 1300
        // vat  = 210  + 10  + 8   = 228
        // total = 1528
        $result = $this->calc()->calculate([
            ['quantity' => 1, 'unit_price' => 1000, 'tax_rate' => 21, 'withholding_rate' => 0],
            ['quantity' => 2, 'unit_price' => 50, 'tax_rate' => 10, 'withholding_rate' => 0],
            ['quantity' => 1, 'unit_price' => 200, 'tax_rate' => 4, 'withholding_rate' => 0],
        ]);

        self::assertSame('1300.00', $result->base);
        self::assertSame('228.00', $result->vat);
        self::assertSame('0.00', $result->withholding);
        self::assertSame('1528.00', $result->total);
    }

    public function test_decimal_inputs_round_correctly(): void
    {
        // qty=3, unit=33.33  → line_total = 99.99
        // IVA 21%: 99.99 * 0.21 = 20.9979 → 21.00 (round half up)
        // total = 99.99 + 21.00 = 120.99
        $result = $this->calc()->calculate([
            ['quantity' => 3, 'unit_price' => '33.33', 'tax_rate' => 21, 'withholding_rate' => 0],
        ]);

        self::assertSame('99.99', $result->base);
        self::assertSame('21.00', $result->vat);
        self::assertSame('120.99', $result->total);
    }

    public function test_line_total_is_returned_per_line(): void
    {
        $result = $this->calc()->calculate([
            ['quantity' => 2, 'unit_price' => 75.50, 'tax_rate' => 21, 'withholding_rate' => 0, 'description' => 'A'],
            ['quantity' => 1, 'unit_price' => 25, 'tax_rate' => 21, 'withholding_rate' => 0, 'description' => 'B'],
        ]);

        self::assertCount(2, $result->lines);
        self::assertSame('151.00', $result->lines[0]['line_total']);
        self::assertSame('25.00', $result->lines[1]['line_total']);
        self::assertSame('A', $result->lines[0]['description']);
    }

    public function test_zero_quantity_or_price_does_not_break(): void
    {
        $result = $this->calc()->calculate([
            ['quantity' => 1, 'unit_price' => 0, 'tax_rate' => 21, 'withholding_rate' => 0],
        ]);

        self::assertSame('0.00', $result->base);
        self::assertSame('0.00', $result->vat);
        self::assertSame('0.00', $result->total);
    }
}
