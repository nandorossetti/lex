<?php

namespace App\Support;

/**
 * Helpers para aritmética monetaria precisa con bcmath (Fase 7 / ADR-0011).
 *
 * Reglas de oro:
 *  - Importes en string decimal "1234.50". NUNCA float intermedios.
 *  - Operaciones internas con escala 4 (mantener cuatro decimales mitiga
 *    errores de redondeo en cadenas de IVA y retenciones).
 *  - Persistencia y respuesta al cliente con escala 2.
 */
final class Money
{
    public const SCALE_INTERNAL = 4;

    public const SCALE_PERSIST = 2;

    /**
     * Normaliza un valor (string|int|float|null) a string decimal con
     * `$scale` posiciones, sin separadores de miles.
     *
     * Acepta float solo como conveniencia para datos heredados; nunca lo
     * uses para construir una cadena de cálculo. Nulos/vacíos → "0.00".
     */
    public static function normalize(string|int|float|null $value, int $scale = self::SCALE_PERSIST): string
    {
        if ($value === null || $value === '') {
            $value = '0';
        }

        if (is_float($value) || is_int($value)) {
            // Forzar formato sin notación científica.
            $value = number_format((float) $value, max($scale, self::SCALE_INTERNAL), '.', '');
        }

        // bcadd("x","0",$scale) es la forma estándar de redondear decimal
        // truncando a $scale posiciones; introducimos un redondeo "half away
        // from zero" manual antes para que 1.005 → 1.01 con escala 2.
        $rounded = self::round((string) $value, $scale);

        return bcadd($rounded, '0', $scale);
    }

    /**
     * Suma con escala fija, conservando precisión.
     */
    public static function add(string $a, string $b, int $scale = self::SCALE_INTERNAL): string
    {
        return bcadd(self::sanitize($a), self::sanitize($b), $scale);
    }

    public static function sub(string $a, string $b, int $scale = self::SCALE_INTERNAL): string
    {
        return bcsub(self::sanitize($a), self::sanitize($b), $scale);
    }

    public static function mul(string $a, string $b, int $scale = self::SCALE_INTERNAL): string
    {
        return bcmul(self::sanitize($a), self::sanitize($b), $scale);
    }

    public static function div(string $a, string $b, int $scale = self::SCALE_INTERNAL): string
    {
        return bcdiv(self::sanitize($a), self::sanitize($b), $scale);
    }

    /**
     * Compara dos importes string. Devuelve -1, 0, 1.
     */
    public static function cmp(string $a, string $b, int $scale = self::SCALE_INTERNAL): int
    {
        return bccomp(self::sanitize($a), self::sanitize($b), $scale);
    }

    /**
     * Redondea una cadena decimal a $scale posiciones con redondeo
     * half-away-from-zero (idéntico a `round()` PHP). bcmath trunca por
     * defecto, así que añadimos 5*10^-(scale+1) antes y truncamos.
     */
    public static function round(string $value, int $scale = self::SCALE_PERSIST): string
    {
        $value = self::sanitize($value);

        if (str_starts_with($value, '-')) {
            return '-'.self::round(substr($value, 1), $scale);
        }

        $bump = '0.'.str_repeat('0', $scale).'5';

        return bcadd($value, $bump, $scale);
    }

    /**
     * Garantiza un máximo (clamp por arriba).
     */
    public static function max(string $a, string $b, int $scale = self::SCALE_INTERNAL): string
    {
        return self::cmp($a, $b, $scale) >= 0 ? $a : $b;
    }

    /**
     * Sanitiza una entrada antes de invocar bcmath (que no acepta cadenas
     * vacías ni números con coma como separador decimal).
     */
    private static function sanitize(string $value): string
    {
        $value = trim($value);

        if ($value === '' || $value === '-') {
            return '0';
        }

        // Aceptar coma decimal por compatibilidad ES, pero normalizamos.
        $value = str_replace([' ', "\xc2\xa0"], '', $value);

        if (substr_count($value, ',') === 1 && substr_count($value, '.') === 0) {
            $value = str_replace(',', '.', $value);
        }

        return $value;
    }
}
