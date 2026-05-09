<?php

namespace App\Enums;

/**
 * Tipos de documento identificativo de un cliente.
 *
 * El nombre se prefija "Client" para evitar colisión con un futuro
 * App\Enums\DocumentType del módulo de gestión documental (Fase 4).
 */
enum ClientDocumentType: string
{
    case Dni = 'dni';
    case Nie = 'nie';
    case Nif = 'nif';
    case Cif = 'cif';
    case Pasaporte = 'pasaporte';
    case Otro = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::Dni => 'DNI',
            self::Nie => 'NIE',
            self::Nif => 'NIF',
            self::Cif => 'CIF',
            self::Pasaporte => 'Pasaporte',
            self::Otro => 'Otro',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}
