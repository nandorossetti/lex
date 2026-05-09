/**
 * Tipos de dominio del módulo Expedientes (Fase 3).
 *
 * Coinciden con los enums PHP en `app/Enums/*.php`. Los Inertia controllers
 * exponen los campos exactamente como aquí.
 */

import type { EnumOption } from '@/types/clients';

// ---------------------------------------------------------------------------
// Enums (unión de strings) — mantienen paridad con los enums PHP.
// ---------------------------------------------------------------------------

export type CaseStatus =
    | 'precliente'
    | 'pendiente_documentacion'
    | 'abierto'
    | 'en_tramite'
    | 'pendiente_juzgado'
    | 'pendiente_cliente'
    | 'vista_senalada'
    | 'sentencia_dictada'
    | 'en_recurso'
    | 'en_ejecucion'
    | 'cerrado'
    | 'archivado';

export type CasePriority = 'baja' | 'normal' | 'alta' | 'urgente';

export type ConfidentialityLevel =
    | 'normal'
    | 'confidencial'
    | 'muy_confidencial'
    | 'especialmente_protegido';

export type LegalArea =
    | 'civil'
    | 'penal'
    | 'familia'
    | 'laboral'
    | 'contencioso_admin'
    | 'mercantil'
    | 'extranjeria'
    | 'administrativo'
    | 'extrajudicial'
    | 'otro';

export type Jurisdiction =
    | 'civil'
    | 'penal'
    | 'contencioso'
    | 'social'
    | 'mercantil'
    | 'militar'
    | 'otra';

export type ProceedingPhase =
    | 'instruccion'
    | 'intermedia'
    | 'juicio'
    | 'recurso'
    | 'ejecucion'
    | 'archivo'
    | 'otra';

export type PartyRole =
    | 'cliente'
    | 'demandante'
    | 'demandado'
    | 'denunciante'
    | 'denunciado'
    | 'investigado'
    | 'testigo'
    | 'perito'
    | 'procurador_propio'
    | 'procurador_contrario'
    | 'letrado_propio'
    | 'letrado_contrario'
    | 'representante_legal'
    | 'familiar'
    | 'empresa_relacionada'
    | 'aseguradora'
    | 'administracion'
    | 'otro';

// ---------------------------------------------------------------------------
// Catálogos `options.*` enviados por el backend.
// ---------------------------------------------------------------------------

export type CaseOptions = {
    legal_areas: EnumOption[];
    statuses: EnumOption[];
    priorities: EnumOption[];
    confidentiality_levels: EnumOption[];
};

export type CaseShowOptions = CaseOptions & {
    party_roles: EnumOption[];
    jurisdictions: EnumOption[];
    proceeding_phases: EnumOption[];
    document_types?: EnumOption[];
    document_statuses?: EnumOption[];
    ocr_statuses?: EnumOption[];
    communication_types?: EnumOption[];
    communication_directions?: EnumOption[];
    communication_visibilities?: EnumOption[];
    provision_statuses?: EnumOption[];
    payment_methods?: EnumOption[];
    expense_types?: EnumOption[];
    invoice_statuses?: EnumOption[];
};

// ---------------------------------------------------------------------------
// Recursos planos.
// ---------------------------------------------------------------------------

export type CaseClientRef = {
    id: number;
    display_name: string | null;
    document_type?: string | null;
    document_number?: string | null;
};

export type CaseResponsibleRef = {
    id: number;
    name: string;
    email?: string | null;
};

/** Fila reducida del listado (cases/index). */
export type CaseListRow = {
    id: number;
    number: string;
    title: string;
    legal_area: LegalArea;
    status: CaseStatus;
    priority: CasePriority;
    confidentiality_level: ConfidentialityLevel;
    opened_at: string | null;
    archived_at: string | null;
    client: CaseClientRef | null;
    responsible: CaseResponsibleRef | null;
};

/** Recurso completo para `cases/show`. */
export type CaseResource = {
    id: number;
    number: string;
    legacy_number: string | null;
    title: string;
    subject: string | null;
    description: string | null;
    legal_area: LegalArea;
    status: CaseStatus;
    priority: CasePriority;
    confidentiality_level: ConfidentialityLevel;
    opened_at: string | null;
    closed_at: string | null;
    archived_at: string | null;
    client: CaseClientRef | null;
    responsible: CaseResponsibleRef | null;
    notes: string | null;
};

/** Datos editables (cases/edit) — payload plano que envía EditController. */
export type CaseEditResource = {
    id: number;
    number: string;
    legacy_number: string | null;
    title: string;
    subject: string | null;
    description: string | null;
    legal_area: LegalArea;
    status: CaseStatus;
    priority: CasePriority;
    confidentiality_level: ConfidentialityLevel;
    opened_at: string | null;
    closed_at: string | null;
    notes: string | null;
    client_id: number;
    responsible_user_id: number | null;
    /**
     * EditController no expone display_name; lo derivamos del payload
     * o lo dejamos en null. La edición no permite cambiar de cliente.
     */
    client?: CaseClientRef | null;
    /**
     * Indica si el expediente ya tiene una contraseña de acceso establecida.
     * Solo es true para expedientes `especialmente_protegido` que han
     * pasado por el flujo de creación. Frontend lo usa para decidir si
     * exigir la password al editar (mantener la actual) o no.
     */
    has_access_password?: boolean;
};

export type CasePartyResource = {
    id: number;
    party_type: PartyRole;
    name: string;
    document_type: string | null;
    document_number: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    represented_party_id: number | null;
    client_id: number | null;
    contact_id: number | null;
};

export type ProceedingCourtRef = {
    id: number;
    name: string;
    city?: string | null;
};

export type ProceedingResource = {
    id: number;
    court: ProceedingCourtRef | null;
    jurisdiction: Jurisdiction | null;
    procedure_type: string | null;
    procedure_number: string | null;
    autos_number: string | null;
    diligences_number?: string | null;
    phase: ProceedingPhase | null;
    status?: string | null;
    admission_date: string | null;
    trial_date: string | null;
    judgment_date: string | null;
    judgment_result?: string | null;
    appeal_deadline?: string | null;
    apud_acta_required: boolean;
    apud_acta_status?: string | null;
    notes?: string | null;
};

// ---------------------------------------------------------------------------
// Permisos sobre el expediente (cases/show).
// ---------------------------------------------------------------------------

export type CasePermissions = {
    canEdit: boolean;
    canArchive: boolean;
    canDelete?: boolean;
    canViewSensitive: boolean;
    canManageParties?: boolean;
    canManageProceedings?: boolean;
    canCreateCommunications?: boolean;
    canViewFinance?: boolean;
    canManageFinance?: boolean;
    canIssueInvoice?: boolean;
    canCancelInvoice?: boolean;
};

// ---------------------------------------------------------------------------
// Juzgados.
// ---------------------------------------------------------------------------

export type CourtListRow = {
    id: number;
    name: string;
    type: string | null;
    jurisdiction: Jurisdiction | null;
    city: string | null;
    judicial_district: string | null;
};

export type CourtResource = CourtListRow & {
    address?: string | null;
    phone?: string | null;
    email?: string | null;
    notes?: string | null;
};

export type CourtAutocompleteResult = {
    id: number;
    name: string;
    jurisdiction: Jurisdiction | null;
    city: string | null;
};

// ---------------------------------------------------------------------------
// Búsqueda de clientes (combo box).
// ---------------------------------------------------------------------------

export type ClientAutocompleteResult = {
    id: number;
    display_name: string;
    document_number_redacted: string | null;
};
