<?php

namespace App\Enums;

/**
 * Clase de mensaje LexNET extraída del descriptor (etiqueta `ClaseMensaje`
 * o equivalente). El mapeo a un conjunto cerrado evita que un descriptor
 * con valores inesperados rompa el flujo: lo desconocido cae en `otros` y
 * el original queda en `metadata.raw_class`.
 */
enum LexnetMessageClass: string
{
    case Notificacion = 'notificacion';
    case Traslado = 'traslado';
    case Citacion = 'citacion';
    case Emplazamiento = 'emplazamiento';
    case Requerimiento = 'requerimiento';
    case Oficio = 'oficio';
    case Mandamiento = 'mandamiento';
    case Acuse = 'acuse';
    case Otros = 'otros';

    public function label(): string
    {
        return match ($this) {
            self::Notificacion => 'Notificación',
            self::Traslado => 'Traslado',
            self::Citacion => 'Citación',
            self::Emplazamiento => 'Emplazamiento',
            self::Requerimiento => 'Requerimiento',
            self::Oficio => 'Oficio',
            self::Mandamiento => 'Mandamiento',
            self::Acuse => 'Acuse',
            self::Otros => 'Otros',
        };
    }

    /**
     * Normaliza un texto recibido del descriptor (ES + variantes).
     */
    public static function fromRaw(?string $raw): self
    {
        if ($raw === null || $raw === '') {
            return self::Otros;
        }

        // Separar en palabras y descartar conectores ("Traslado de copias"
        // → "trasladocopias", "Acuse de recibo" → "acuserecibo"); collapsar
        // sin más dejaba "trasladodecopias" y los alias nunca casaban.
        $words = preg_split(
            '/[^a-zñ]+/u',
            mb_strtolower(self::stripAccents($raw)),
            -1,
            PREG_SPLIT_NO_EMPTY,
        ) ?: [];

        $stopwords = ['de', 'del', 'la', 'las', 'el', 'los', 'y', 'con', 'a'];
        $normalized = implode('', array_filter(
            $words,
            static fn (string $w): bool => ! in_array($w, $stopwords, true),
        ));

        return match ($normalized) {
            'notificacion', 'notif' => self::Notificacion,
            'traslado', 'trasladocopias' => self::Traslado,
            'citacion' => self::Citacion,
            'emplazamiento' => self::Emplazamiento,
            'requerimiento' => self::Requerimiento,
            'oficio' => self::Oficio,
            'mandamiento' => self::Mandamiento,
            'acuse', 'acuserecibo' => self::Acuse,
            default => self::Otros,
        };
    }

    private static function stripAccents(string $value): string
    {
        return strtr($value, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U',
            'ü' => 'u', 'Ü' => 'U',
        ]);
    }
}
