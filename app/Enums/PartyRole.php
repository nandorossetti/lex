<?php

namespace App\Enums;

/**
 * Roles que puede adoptar una parte/profesional dentro de un expediente
 * (CLAUDE.md sec. 7.5 + sec. 1 — Fase 3).
 */
enum PartyRole: string
{
    case Cliente = 'cliente';
    case Demandante = 'demandante';
    case Demandado = 'demandado';
    case Denunciante = 'denunciante';
    case Denunciado = 'denunciado';
    case Investigado = 'investigado';
    case Testigo = 'testigo';
    case Perito = 'perito';
    case ProcuradorPropio = 'procurador_propio';
    case ProcuradorContrario = 'procurador_contrario';
    case LetradoPropio = 'letrado_propio';
    case LetradoContrario = 'letrado_contrario';
    case RepresentanteLegal = 'representante_legal';
    case Familiar = 'familiar';
    case EmpresaRelacionada = 'empresa_relacionada';
    case Aseguradora = 'aseguradora';
    case Administracion = 'administracion';
    case Otro = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::Cliente => 'Cliente',
            self::Demandante => 'Demandante',
            self::Demandado => 'Demandado',
            self::Denunciante => 'Denunciante',
            self::Denunciado => 'Denunciado',
            self::Investigado => 'Investigado',
            self::Testigo => 'Testigo',
            self::Perito => 'Perito',
            self::ProcuradorPropio => 'Procurador propio',
            self::ProcuradorContrario => 'Procurador contrario',
            self::LetradoPropio => 'Letrado propio',
            self::LetradoContrario => 'Letrado contrario',
            self::RepresentanteLegal => 'Representante legal',
            self::Familiar => 'Familiar',
            self::EmpresaRelacionada => 'Empresa relacionada',
            self::Aseguradora => 'Aseguradora',
            self::Administracion => 'Administración',
            self::Otro => 'Otro',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $r) => $r->value, self::cases());
    }
}
