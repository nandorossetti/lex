<?php

namespace App\Enums;

enum Jurisdiction: string
{
    case Civil = 'civil';
    case Penal = 'penal';
    case Contencioso = 'contencioso';
    case Social = 'social';
    case Mercantil = 'mercantil';
    case Militar = 'militar';
    case Otra = 'otra';

    public function label(): string
    {
        return match ($this) {
            self::Civil => 'Civil',
            self::Penal => 'Penal',
            self::Contencioso => 'Contencioso-administrativo',
            self::Social => 'Social',
            self::Mercantil => 'Mercantil',
            self::Militar => 'Militar',
            self::Otra => 'Otra',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $j) => $j->value, self::cases());
    }
}
