<?php

namespace App\Enums;

/**
 * Estados documentales (CLAUDE.md sec. 2 Fase 4).
 */
enum DocumentStatus: string
{
    case Borrador = 'borrador';
    case Final = 'final';
    case Firmado = 'firmado';
    case Presentado = 'presentado';
    case Recibido = 'recibido';
    case Archivado = 'archivado';

    public function label(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Final => 'Final',
            self::Firmado => 'Firmado',
            self::Presentado => 'Presentado',
            self::Recibido => 'Recibido',
            self::Archivado => 'Archivado',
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
