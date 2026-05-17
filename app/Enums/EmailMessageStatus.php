<?php

namespace App\Enums;

/**
 * Estado operativo de un email importado en la bandeja interna.
 *
 *  - `pendiente`: sincronizado, sin acción del usuario.
 *  - `vinculado`: enlazado a un expediente (creó Communication +
 *    eventualmente Documents para los adjuntos).
 *  - `ignorado`: el usuario marcó el email como no relevante; se oculta
 *    de la bandeja por defecto.
 */
enum EmailMessageStatus: string
{
    case Pendiente = 'pendiente';
    case Vinculado = 'vinculado';
    case Ignorado = 'ignorado';

    public function label(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::Vinculado => 'Vinculado',
            self::Ignorado => 'Ignorado',
        };
    }
}
