<?php

namespace App\Enums;

enum ProceedingPhase: string
{
    case Instruccion = 'instruccion';
    case Intermedia = 'intermedia';
    case Juicio = 'juicio';
    case Recurso = 'recurso';
    case Ejecucion = 'ejecucion';
    case Archivo = 'archivo';
    case Otra = 'otra';

    public function label(): string
    {
        return match ($this) {
            self::Instruccion => 'Instrucción',
            self::Intermedia => 'Fase intermedia',
            self::Juicio => 'Juicio',
            self::Recurso => 'Recurso',
            self::Ejecucion => 'Ejecución',
            self::Archivo => 'Archivo',
            self::Otra => 'Otra',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $p) => $p->value, self::cases());
    }
}
