<?php

namespace App\Enums;

/**
 * Tipo de comunicación registrada en el timeline del expediente
 * (CLAUDE.md sec. 5 Fase 5).
 */
enum CommunicationType: string
{
    case Llamada = 'llamada';
    case Email = 'email';
    case Reunion = 'reunion';
    case Whatsapp = 'whatsapp';
    case Burofax = 'burofax';
    case Carta = 'carta';
    case Videollamada = 'videollamada';
    case Comparecencia = 'comparecencia';
    case NotaInterna = 'nota_interna';
    case Otro = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::Llamada => 'Llamada',
            self::Email => 'Email',
            self::Reunion => 'Reunión',
            self::Whatsapp => 'WhatsApp',
            self::Burofax => 'Burofax',
            self::Carta => 'Carta',
            self::Videollamada => 'Videollamada',
            self::Comparecencia => 'Comparecencia',
            self::NotaInterna => 'Nota interna',
            self::Otro => 'Otro',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}
