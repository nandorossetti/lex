<?php

namespace App\Enums;

/**
 * Formas de pago aceptadas en provisiones y pagos (Fase 7).
 */
enum PaymentMethod: string
{
    case Efectivo = 'efectivo';
    case Transferencia = 'transferencia';
    case Tarjeta = 'tarjeta';
    case Bizum = 'bizum';
    case Paypal = 'paypal';
    case Cheque = 'cheque';
    case Otro = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::Efectivo => 'Efectivo',
            self::Transferencia => 'Transferencia',
            self::Tarjeta => 'Tarjeta',
            self::Bizum => 'Bizum',
            self::Paypal => 'PayPal',
            self::Cheque => 'Cheque',
            self::Otro => 'Otro',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $m) => $m->value, self::cases());
    }
}
