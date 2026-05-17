<?php

namespace App\Enums;

enum EmailAccountEncryption: string
{
    case Ssl = 'ssl';
    case Tls = 'tls';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Ssl => 'SSL/TLS implícito (puerto 993)',
            self::Tls => 'STARTTLS (puerto 143)',
            self::None => 'Sin cifrado (no recomendado)',
        };
    }
}
