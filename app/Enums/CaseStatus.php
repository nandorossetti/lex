<?php

namespace App\Enums;

/**
 * Estados del expediente (CLAUDE.md sec. 1 — Fase 3, ADR-0014).
 *
 * Regla rígida del MVP: revertir desde `archivado` está prohibido. El resto
 * de transiciones es permisivo (cualquier estado → cualquier otro).
 */
enum CaseStatus: string
{
    case Precliente = 'precliente';
    case PendienteDocumentacion = 'pendiente_documentacion';
    case Abierto = 'abierto';
    case EnTramite = 'en_tramite';
    case PendienteJuzgado = 'pendiente_juzgado';
    case PendienteCliente = 'pendiente_cliente';
    case VistaSenalada = 'vista_senalada';
    case SentenciaDictada = 'sentencia_dictada';
    case EnRecurso = 'en_recurso';
    case EnEjecucion = 'en_ejecucion';
    case Cerrado = 'cerrado';
    case Archivado = 'archivado';

    public function label(): string
    {
        return match ($this) {
            self::Precliente => 'Precliente',
            self::PendienteDocumentacion => 'Pendiente de documentación',
            self::Abierto => 'Abierto',
            self::EnTramite => 'En trámite',
            self::PendienteJuzgado => 'Pendiente de juzgado',
            self::PendienteCliente => 'Pendiente de cliente',
            self::VistaSenalada => 'Vista señalada',
            self::SentenciaDictada => 'Sentencia dictada',
            self::EnRecurso => 'En recurso',
            self::EnEjecucion => 'En ejecución',
            self::Cerrado => 'Cerrado',
            self::Archivado => 'Archivado',
        };
    }

    /**
     * Comprueba si una transición desde el estado actual hacia $next es válida.
     *
     * MVP: prohibimos salir de `archivado` hacia cualquier otro estado.
     * El resto de transiciones se aceptan sin restricción adicional.
     */
    public function canTransitionTo(self $next): bool
    {
        if ($this === self::Archivado && $next !== self::Archivado) {
            return false;
        }

        return true;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
