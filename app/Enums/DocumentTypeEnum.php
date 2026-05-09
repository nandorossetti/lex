<?php

namespace App\Enums;

/**
 * Tipos documentales para `documents.document_type` (CLAUDE.md sec. 2 Fase 4).
 *
 * Catálogo cerrado: usado en validación de subida y como dominio para la
 * sugerencia automática del analyzer (Anthropic).
 */
enum DocumentTypeEnum: string
{
    case IdentificacionCliente = 'identificacion_cliente';
    case HojaEncargo = 'hoja_encargo';
    case DocumentacionInicial = 'documentacion_inicial';
    case Demanda = 'demanda';
    case Contestacion = 'contestacion';
    case Escrito = 'escrito';
    case Prueba = 'prueba';
    case Resolucion = 'resolucion';
    case Sentencia = 'sentencia';
    case Recurso = 'recurso';
    case Comunicacion = 'comunicacion';
    case Factura = 'factura';
    case JustificantePago = 'justificante_pago';
    case ApudActa = 'apud_acta';
    case Otro = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::IdentificacionCliente => 'Identificación del cliente',
            self::HojaEncargo => 'Hoja de encargo',
            self::DocumentacionInicial => 'Documentación inicial',
            self::Demanda => 'Demanda',
            self::Contestacion => 'Contestación',
            self::Escrito => 'Escrito',
            self::Prueba => 'Prueba',
            self::Resolucion => 'Resolución',
            self::Sentencia => 'Sentencia',
            self::Recurso => 'Recurso',
            self::Comunicacion => 'Comunicación',
            self::Factura => 'Factura',
            self::JustificantePago => 'Justificante de pago',
            self::ApudActa => 'Apud acta',
            self::Otro => 'Otro',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
