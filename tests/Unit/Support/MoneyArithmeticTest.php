<?php

namespace Tests\Unit\Support;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

/**
 * Cobertura unitaria de App\Support\Money: normalización, redondeo
 * half-away-from-zero, suma/resta/mul/div, comparación, max y saneado de
 * entradas (coma decimal, espacios, NBSP, nulos, signo suelto).
 *
 * No usa la BD: TestCase de PHPUnit puro para que sea rápido y aislado.
 */
class MoneyArithmeticTest extends TestCase
{
    public function test_normalize_null_and_empty_become_zero(): void
    {
        self::assertSame('0.00', Money::normalize(null));
        self::assertSame('0.00', Money::normalize(''));
    }

    public function test_normalize_rounds_half_away_from_zero_at_persist_scale(): void
    {
        // 1.005 → 1.01 con escala 2 (half away from zero).
        self::assertSame('1.01', Money::normalize('1.005'));
        self::assertSame('2.00', Money::normalize('1.995'));
    }

    public function test_normalize_accepts_int_and_float_legacy_values(): void
    {
        self::assertSame('100.00', Money::normalize(100));
        self::assertSame('100.50', Money::normalize(100.5));
        // Trampa clásica del float: 0.1 + 0.2; pasado como float ya formateado.
        self::assertSame('0.30', Money::normalize(0.1 + 0.2));
    }

    public function test_normalize_handles_spanish_comma_decimal_separator(): void
    {
        self::assertSame('1234.50', Money::normalize('1234,50'));
    }

    public function test_normalize_negative_values(): void
    {
        self::assertSame('-1.01', Money::normalize('-1.005'));
        self::assertSame('-50.00', Money::normalize('-50'));
    }

    public function test_add_sub_mul_div_keep_internal_scale(): void
    {
        self::assertSame('3.0000', Money::add('1.5', '1.5'));
        self::assertSame('0.5000', Money::sub('2.0', '1.5'));
        self::assertSame('6.0000', Money::mul('2', '3'));
        self::assertSame('0.3333', Money::div('1', '3'));
    }

    public function test_addition_chain_is_precise(): void
    {
        $sum = '0';
        for ($i = 0; $i < 10; $i++) {
            $sum = Money::add($sum, '0.10');
        }

        self::assertSame('1.0000', $sum);
        self::assertSame('1.00', Money::normalize($sum));
    }

    public function test_one_third_times_three_equals_one_after_round(): void
    {
        $third = Money::div('1', '3', 10); // 0.3333333333
        $whole = Money::mul($third, '3', 10);

        // Sin redondear queda 0.9999999999; normalize a 2 → 1.00.
        self::assertSame('1.00', Money::normalize($whole));
    }

    public function test_cmp_returns_minus_one_zero_one(): void
    {
        self::assertSame(-1, Money::cmp('1.00', '2.00'));
        self::assertSame(0, Money::cmp('1.00', '1.0000'));
        self::assertSame(1, Money::cmp('2.50', '2.49'));
    }

    public function test_max_returns_greater_amount(): void
    {
        self::assertSame('5.00', Money::max('5.00', '3.00'));
        self::assertSame('3.00', Money::max('1.00', '3.00'));
        // Empate → devuelve el primero.
        self::assertSame('2.00', Money::max('2.00', '2.0000'));
    }

    public function test_round_negative_delegates_to_positive_branch(): void
    {
        self::assertSame('-1.01', Money::round('-1.005', 2));
        self::assertSame('-0.00', Money::round('-0.001', 2));
    }

    public function test_sanitize_handles_lone_minus_and_nbsp_and_spaces(): void
    {
        // "-" suelto → 0; espacios y NBSP eliminados.
        self::assertSame('0.0000', Money::add('-', '0'));
        self::assertSame('1234.5600', Money::add("1\xc2\xa0234,56", '0'));
        self::assertSame('1000.0000', Money::add('1 000', '0'));
    }

    public function test_round_explicit_scale_zero(): void
    {
        self::assertSame('3', Money::round('2.5', 0));
        self::assertSame('2', Money::round('2.4', 0));
    }
}
