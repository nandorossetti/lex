<?php

namespace App\Enums;

enum ReminderChannel: string
{
    case Database = 'database';
    case Email = 'email';

    public function label(): string
    {
        return match ($this) {
            self::Database => 'En la aplicación',
            self::Email => 'Correo electrónico',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
