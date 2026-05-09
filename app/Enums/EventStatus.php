<?php

namespace App\Enums;

enum EventStatus: string
{
    case Programado = 'programado';
    case Confirmado = 'confirmado';
    case Realizado = 'realizado';
    case Cancelado = 'cancelado';

    public function label(): string
    {
        return match ($this) {
            self::Programado => 'Programado',
            self::Confirmado => 'Confirmado',
            self::Realizado => 'Realizado',
            self::Cancelado => 'Cancelado',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
