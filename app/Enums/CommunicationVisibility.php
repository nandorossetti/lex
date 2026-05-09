<?php

namespace App\Enums;

/**
 * Visibilidad de la comunicación dentro del despacho.
 *
 * - `interna`      Visible para todos los usuarios internos con acceso al caso.
 * - `cliente`      Visible internamente y, en futuro, para portal cliente.
 * - `confidencial` SOLO admin/dirección o el usuario que la registró pueden
 *                  verla. El resto de roles (incluido el abogado responsable
 *                  del caso) no la ve en listados ni timeline.
 */
enum CommunicationVisibility: string
{
    case Interna = 'interna';
    case Cliente = 'cliente';
    case Confidencial = 'confidencial';

    public function label(): string
    {
        return match ($this) {
            self::Interna => 'Interna',
            self::Cliente => 'Cliente',
            self::Confidencial => 'Confidencial',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $v) => $v->value, self::cases());
    }
}
