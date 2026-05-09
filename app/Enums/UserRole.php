<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Direccion = 'direccion';
    case Abogado = 'abogado';
    case Administrativo = 'administrativo';
    case Contabilidad = 'contabilidad';
    case ColaboradorExterno = 'colaborador_externo';
    case SoloLectura = 'solo_lectura';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrador',
            self::Direccion => 'Dirección',
            self::Abogado => 'Abogado',
            self::Administrativo => 'Administrativo',
            self::Contabilidad => 'Contabilidad',
            self::ColaboradorExterno => 'Colaborador externo',
            self::SoloLectura => 'Solo lectura',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $r) => $r->value, self::cases());
    }
}
