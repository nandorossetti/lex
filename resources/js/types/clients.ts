/**
 * Tipos de dominio del módulo Clientes (Fase 2).
 *
 * Coinciden con los enums PHP en `app/Enums/Client*.php` y `app/Enums/ContactChannel.php`.
 * Los Inertia controllers exponen los campos exactamente como aquí.
 */

export type ClientType =
    | 'persona_fisica'
    | 'persona_juridica'
    | 'autonomo'
    | 'comunidad_propietarios'
    | 'administracion'
    | 'otro';

export type ClientDocumentType =
    | 'dni'
    | 'nie'
    | 'nif'
    | 'cif'
    | 'pasaporte'
    | 'otro';

export type ContactChannel = 'email' | 'telefono' | 'whatsapp' | 'postal';

/** Opción serializada por los controllers para selects. */
export type EnumOption = { value: string; label: string };

/** Catálogos comunes que el backend pasa como `options`. */
export type ClientOptions = {
    types: EnumOption[];
    document_types: EnumOption[];
    contact_channels: EnumOption[];
};

/** Direcciones se persisten como JSON; subforms los desglosan. */
export type ClientAddress = {
    street?: string | null;
    postal_code?: string | null;
    city?: string | null;
    province?: string | null;
    country?: string | null;
} | null;

/** Fila reducida del listado (sin campos sensibles, sec. 1.3 CLAUDE.md). */
export type ClientListRow = {
    id: number;
    type: ClientType;
    display_name: string;
    document_type: ClientDocumentType | null;
    document_number: string | null;
    primary_phone: string | null;
    primary_email: string | null;
    created_at: string | null;
    /** Siempre null en listado: nunca exponer en la fila. */
    notes: null;
    fiscal_address: null;
    notification_address: null;
};

export type ClientContact = {
    id: number;
    name: string;
    role: string | null;
    phone: string | null;
    email: string | null;
    fax: string | null;
    company: string | null;
    is_primary: boolean;
};

/** Recurso completo para `clients/show` y `clients/edit`. */
export type ClientResource = {
    id: number;
    type: ClientType;
    name: string | null;
    surname: string | null;
    business_name: string | null;
    display_name: string;
    document_type: ClientDocumentType | null;
    document_number: string | null;
    birth_date: string | null;
    nationality: string | null;
    marital_status: string | null;
    profession: string | null;
    preferred_contact_channel: ContactChannel | null;
    data_protection_notice_delivered_at: string | null;
    /** Null si el rol no ve campos sensibles. */
    notes: string | null;
    fiscal_address: ClientAddress;
    notification_address: ClientAddress;
    contacts: ClientContact[];
    created_at: string | null;
    updated_at: string | null;
};

/** Forma del JSON devuelto por POST /clientes/comprobar-duplicado. */
export type DuplicateCheckResponse = {
    exact: {
        id: number;
        display_name: string;
        document_number: string | null;
        document_type: ClientDocumentType | null;
    } | null;
    similar: Array<{
        id: number;
        display_name: string;
        score: number;
        reason: string;
        reasons: string[];
        document_type: ClientDocumentType | null;
        document_number: string | null;
    }>;
};

/** Payload que enviamos al endpoint de detección. */
export type DuplicateCheckPayload = {
    document_type?: string | null;
    document_number?: string | null;
    email?: string | null;
    phone?: string | null;
    name?: string | null;
    surname?: string | null;
    business_name?: string | null;
};
