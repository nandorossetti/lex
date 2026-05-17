<?php

namespace App\Enums;

/**
 * Estado operativo de la notificación LexNET en el ERP. La sincronización
 * "real" la hace el portal LexNET; aquí trazamos lo que el despacho ha
 * hecho con cada mensaje descargado.
 *
 *  - `pendiente`: importada pero nadie ha confirmado lectura/acuse.
 *  - `acuse_recibido`: el usuario ha marcado la notificación como acusada
 *    (equivalente a "leída" desde el punto de vista interno).
 *  - `vinculada`: enlazada a un expediente; los archivos pueden estar ya
 *    promocionados a `documents` si el usuario eligió esa opción.
 *  - `archivada`: cerrada/no relevante; no aparece en bandeja por defecto.
 */
enum LexnetNotificationStatus: string
{
    case Pendiente = 'pendiente';
    case AcuseRecibido = 'acuse_recibido';
    case Vinculada = 'vinculada';
    case Archivada = 'archivada';

    public function label(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::AcuseRecibido => 'Acuse recibido',
            self::Vinculada => 'Vinculada a expediente',
            self::Archivada => 'Archivada',
        };
    }
}
