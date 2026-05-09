<?php

namespace App\Enums;

enum TaskStatus: string
{
    case Pendiente = 'pendiente';
    case EnCurso = 'en_curso';
    case Bloqueada = 'bloqueada';
    case EnRevision = 'en_revision';
    case Completada = 'completada';
    case Cancelada = 'cancelada';

    public function label(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::EnCurso => 'En curso',
            self::Bloqueada => 'Bloqueada',
            self::EnRevision => 'En revisión',
            self::Completada => 'Completada',
            self::Cancelada => 'Cancelada',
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
