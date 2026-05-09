<?php

namespace Tests\Feature\Finance;

use App\Services\Finance\InvoiceTotalsCalculator;
use App\Support\Money;
use Tests\TestCase;

/**
 * Precisión decimal de la aritmética monetaria (ADR-0011).
 *
 * Si fallan estos tests, hay un float colado en algún punto.
 */
class MoneyDecimalPrecisionTest extends TestCase
{
    public function test_classic_floating_point_trap_does_not_appear(): void
    {
        // 0.1 + 0.2 + 0.3 con floats produce 0.6000000000000001 en IEEE 754.
        // Con bcmath debe ser exactamente "0.60".
        $result = Money::add(
            Money::add('0.1', '0.2', Money::SCALE_INTERNAL),
            '0.3',
            Money::SCALE_INTERNAL,
        );

        self::assertSame('0.60', Money::normalize($result));
    }

    public function test_invoice_lines_one_third_times_three_equals_one(): void
    {
        // 1/3 redondeado a 2 decimales es 0.33; 0.33 * 3 = 0.99.
        // Pero si la línea es qty=3, unit=0.33: line_total = 0.99 (esperado).
        $calc = app(InvoiceTotalsCalculator::class);
        $result = $calc->calculate([
            ['quantity' => 3, 'unit_price' => '0.33', 'tax_rate' => 0, 'withholding_rate' => 0],
        ]);

        self::assertSame('0.99', $result->base);
        self::assertSame('0.99', $result->total);
    }

    public function test_high_precision_internal_then_round_to_two(): void
    {
        // qty=7, unit=14.2857
        // 7 * 14.2857 = 99.9999 (con escala 4)
        // redondeo a 2 → 100.00
        $calc = app(InvoiceTotalsCalculator::class);
        $result = $calc->calculate([
            ['quantity' => 7, 'unit_price' => '14.2857', 'tax_rate' => 0, 'withholding_rate' => 0],
        ]);

        self::assertSame('100.00', $result->base);
    }

    public function test_round_half_away_from_zero(): void
    {
        // 1.005 → 1.01 (half away from zero, NO banker's rounding).
        self::assertSame('1.01', Money::normalize('1.005'));
        self::assertSame('1.02', Money::normalize('1.015'));
    }

    public function test_negative_amounts_round_correctly(): void
    {
        // -1.005 → -1.01 (away from zero).
        self::assertSame('-1.01', Money::normalize('-1.005'));
    }

    public function test_addition_chain_precise(): void
    {
        // Suma de muchas cantidades pequeñas no acumula error.
        $sum = '0';
        for ($i = 0; $i < 100; $i++) {
            $sum = Money::add($sum, '0.01', Money::SCALE_INTERNAL);
        }

        self::assertSame('1.00', Money::normalize($sum));
    }

    public function test_mixed_tax_rates_precision(): void
    {
        // Caso que pone a prueba la separación entre IVA por línea y agregación.
        // L1: qty=1, unit=33.33, IVA=21 → vat=6.9993 → 7.00 (rounded final)
        // L2: qty=1, unit=66.67, IVA=21 → vat=14.0007 → 14.00 (rounded)
        // Sum vat (sin round) = 21.0000 → 21.00. Base = 100.00. Total = 121.00.
        $calc = app(InvoiceTotalsCalculator::class);
        $result = $calc->calculate([
            ['quantity' => 1, 'unit_price' => '33.33', 'tax_rate' => 21, 'withholding_rate' => 0],
            ['quantity' => 1, 'unit_price' => '66.67', 'tax_rate' => 21, 'withholding_rate' => 0],
        ]);

        self::assertSame('100.00', $result->base);
        self::assertSame('21.00', $result->vat);
        self::assertSame('121.00', $result->total);
    }
}
