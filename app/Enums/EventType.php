<?php

namespace App\Enums;

/**
 * Tipos de evento de agenda (CLAUDE.md sec. 5 / Fase 6).
 */
enum EventType: string
{
    case Juicio = 'juicio';
    case Vista = 'vista';
    case Reunion = 'reunion';
    case Llamada = 'llamada';
    case Vencimiento = 'vencimiento';
    case PlazoProcesal = 'plazo_procesal';
    case Recordatorio = 'recordatorio';
    case Otro = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::Juicio => 'Juicio',
            self::Vista => 'Vista',
            self::Reunion => 'Reunión',
            self::Llamada => 'Llamada',
            self::Vencimiento => 'Vencimiento',
            self::PlazoProcesal => 'Plazo procesal',
            self::Recordatorio => 'Recordatorio',
            self::Otro => 'Otro',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}
