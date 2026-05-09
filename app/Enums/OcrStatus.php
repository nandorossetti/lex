<?php

namespace App\Enums;

/**
 * Estado del análisis documental / OCR (CLAUDE.md sec. 14).
 *
 *  - pending    -> recién subido, aún no procesado.
 *  - processing -> el job está en curso.
 *  - done       -> texto extraído y persistido en `ocr_text`.
 *  - failed     -> el adaptador agotó reintentos.
 *  - skipped    -> el analyzer está en modo Null o el mime está en la lista
 *                   de exclusiones.
 */
enum OcrStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Done = 'done';
    case Failed = 'failed';
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente',
            self::Processing => 'En proceso',
            self::Done => 'Completado',
            self::Failed => 'Fallido',
            self::Skipped => 'Omitido',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
