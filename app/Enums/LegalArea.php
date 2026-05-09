<?php

namespace App\Enums;

/**
 * Materias jurídicas iniciales (CLAUDE.md sec. 1 — Fase 3, sec. 7.4).
 */
enum LegalArea: string
{
    case Civil = 'civil';
    case Penal = 'penal';
    case Familia = 'familia';
    case Laboral = 'laboral';
    case ContenciosoAdministrativo = 'contencioso_admin';
    case Mercantil = 'mercantil';
    case Extranjeria = 'extranjeria';
    case Administrativo = 'administrativo';
    case Extrajudicial = 'extrajudicial';
    case Otro = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::Civil => 'Civil',
            self::Penal => 'Penal',
            self::Familia => 'Familia',
            self::Laboral => 'Laboral',
            self::ContenciosoAdministrativo => 'Contencioso-administrativo',
            self::Mercantil => 'Mercantil',
            self::Extranjeria => 'Extranjería',
            self::Administrativo => 'Administrativo',
            self::Extrajudicial => 'Extrajudicial',
            self::Otro => 'Otro',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $a) => $a->value, self::cases());
    }
}
