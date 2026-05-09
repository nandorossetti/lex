<?php

namespace App\Enums;

/**
 * Tipos de cliente soportados (CLAUDE.md sec. 2 — Fase 2).
 *
 * Determina la forma del registro y las reglas condicionales de validación
 * (persona física requiere nombre+apellidos; persona jurídica requiere razón
 * social).
 */
enum ClientType: string
{
    case PersonaFisica = 'persona_fisica';
    case PersonaJuridica = 'persona_juridica';
    case Autonomo = 'autonomo';
    case ComunidadPropietarios = 'comunidad_propietarios';
    case Administracion = 'administracion';
    case Otro = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::PersonaFisica => 'Persona física',
            self::PersonaJuridica => 'Persona jurídica',
            self::Autonomo => 'Autónomo',
            self::ComunidadPropietarios => 'Comunidad de propietarios',
            self::Administracion => 'Administración pública',
            self::Otro => 'Otro',
        };
    }

    /**
     * Indica si el tipo se identifica con datos individuales (nombre+apellidos)
     * o con razón social.
     */
    public function isIndividual(): bool
    {
        return match ($this) {
            self::PersonaFisica, self::Autonomo => true,
            default => false,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}
