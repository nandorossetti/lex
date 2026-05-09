<?php

namespace App\Enums;

/**
 * Sentido de la comunicación (entrante/saliente/interna).
 */
enum CommunicationDirection: string
{
    case Entrante = 'entrante';
    case Saliente = 'saliente';
    case Interna = 'interna';

    public function label(): string
    {
        return match ($this) {
            self::Entrante => 'Entrante',
            self::Saliente => 'Saliente',
            self::Interna => 'Interna',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $d) => $d->value, self::cases());
    }
}
