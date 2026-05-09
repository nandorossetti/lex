<?php

namespace App\Enums;

/**
 * Tipos de gasto imputable al expediente (Fase 7 — CLAUDE.md sec. 7.15).
 */
enum ExpenseType: string
{
    case Honorarios = 'honorarios';
    case Suplidos = 'suplidos';
    case Tasas = 'tasas';
    case Procurador = 'procurador';
    case Perito = 'perito';
    case Desplazamiento = 'desplazamiento';
    case Otro = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::Honorarios => 'Honorarios',
            self::Suplidos => 'Suplidos',
            self::Tasas => 'Tasas',
            self::Procurador => 'Procurador',
            self::Perito => 'Perito',
            self::Desplazamiento => 'Desplazamiento',
            self::Otro => 'Otro',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}
