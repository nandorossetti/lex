<?php

namespace App\Enums;

/**
 * Niveles de confidencialidad (CLAUDE.md sec. 7.4 + sec. 10).
 *
 *   normal                  → 0
 *   confidencial            → 1
 *   muy_confidencial        → 2  (requiere `cases.viewSensitive`)
 *   especialmente_protegido → 3  (requiere `cases.viewSensitive`)
 */
enum ConfidentialityLevel: string
{
    case Normal = 'normal';
    case Confidencial = 'confidencial';
    case MuyConfidencial = 'muy_confidencial';
    case EspecialmenteProtegido = 'especialmente_protegido';

    public function label(): string
    {
        return match ($this) {
            self::Normal => 'Normal',
            self::Confidencial => 'Confidencial',
            self::MuyConfidencial => 'Muy confidencial',
            self::EspecialmenteProtegido => 'Especialmente protegido',
        };
    }

    public function level(): int
    {
        return match ($this) {
            self::Normal => 0,
            self::Confidencial => 1,
            self::MuyConfidencial => 2,
            self::EspecialmenteProtegido => 3,
        };
    }

    public function isAtLeast(self $other): bool
    {
        return $this->level() >= $other->level();
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
