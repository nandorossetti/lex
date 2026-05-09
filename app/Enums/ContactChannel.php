<?php

namespace App\Enums;

/**
 * Canal preferente de comunicación con el cliente.
 */
enum ContactChannel: string
{
    case Email = 'email';
    case Telefono = 'telefono';
    case Whatsapp = 'whatsapp';
    case Postal = 'postal';

    public function label(): string
    {
        return match ($this) {
            self::Email => 'Correo electrónico',
            self::Telefono => 'Teléfono',
            self::Whatsapp => 'WhatsApp',
            self::Postal => 'Correo postal',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
