<?php

namespace App\Enums;

/**
 * Estados del ciclo de vida de una factura básica (Fase 7).
 *
 * Transiciones permitidas:
 *   borrador -> emitida -> cobrada
 *   borrador -> anulada
 *   emitida  -> anulada
 *
 * Una factura anulada no acepta pagos nuevos.
 */
enum InvoiceStatus: string
{
    case Borrador = 'borrador';
    case Emitida = 'emitida';
    case Cobrada = 'cobrada';
    case Anulada = 'anulada';

    public function label(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Emitida => 'Emitida',
            self::Cobrada => 'Cobrada',
            self::Anulada => 'Anulada',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
