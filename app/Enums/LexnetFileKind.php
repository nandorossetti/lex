<?php

namespace App\Enums;

/**
 * Rol que cumple cada fichero dentro del paquete LexNET.
 *
 *  - `descriptor`: el XML que describe el mensaje (DescriptorMensaje.xml o
 *    equivalente). Siempre debe existir; sin él rechazamos la importación.
 *  - `acuse`: PDF del acuse de recibo emitido por LexNET.
 *  - `escrito`: documento principal de la notificación (resolución,
 *    diligencia, providencia…).
 *  - `anexo`: cualquier adjunto auxiliar.
 *  - `firma`: ficheros de firma electrónica (CSIG, p7s, etc.).
 *  - `otro`: archivos que no encajan en lo anterior y conservamos por
 *    integridad del paquete.
 */
enum LexnetFileKind: string
{
    case Descriptor = 'descriptor';
    case Acuse = 'acuse';
    case Escrito = 'escrito';
    case Anexo = 'anexo';
    case Firma = 'firma';
    case Otro = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::Descriptor => 'Descriptor',
            self::Acuse => 'Acuse',
            self::Escrito => 'Escrito principal',
            self::Anexo => 'Anexo',
            self::Firma => 'Firma electrónica',
            self::Otro => 'Otro',
        };
    }
}
