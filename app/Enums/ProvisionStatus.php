<?php

namespace App\Enums;

/**
 * Estados del ciclo de vida de una provisión de fondos
 * (CLAUDE.md sec. 7 / Fase 7).
 */
enum ProvisionStatus: string
{
    case Solicitada = 'solicitada';
    case ParcialmenteRecibida = 'parcialmente_recibida';
    case Recibida = 'recibida';
    case Aplicada = 'aplicada';
    case Devuelta = 'devuelta';
    case Cancelada = 'cancelada';

    public function label(): string
    {
        return match ($this) {
            self::Solicitada => 'Solicitada',
            self::ParcialmenteRecibida => 'Parcialmente recibida',
            self::Recibida => 'Recibida',
            self::Aplicada => 'Aplicada',
            self::Devuelta => 'Devuelta',
            self::Cancelada => 'Cancelada',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
