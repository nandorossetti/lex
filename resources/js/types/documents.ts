/**
 * Tipos de dominio del módulo Documentos (Fase 4).
 *
 * Coinciden con los enums PHP en `app/Enums/DocumentTypeEnum.php`,
 * `DocumentStatus.php`, `OcrStatus.php` y `ConfidentialityLevel.php`.
 */

import type { ConfidentialityLevel } from '@/types/cases';
import type { EnumOption } from '@/types/clients';

export type DocumentType =
    | 'identificacion_cliente'
    | 'hoja_encargo'
    | 'documentacion_inicial'
    | 'demanda'
    | 'contestacion'
    | 'escrito'
    | 'prueba'
    | 'resolucion'
    | 'sentencia'
    | 'recurso'
    | 'comunicacion'
    | 'factura'
    | 'justificante_pago'
    | 'apud_acta'
    | 'otro';

export type DocumentStatus =
    | 'borrador'
    | 'final'
    | 'firmado'
    | 'presentado'
    | 'recibido'
    | 'archivado';

export type OcrStatus =
    | 'pending'
    | 'processing'
    | 'done'
    | 'failed'
    | 'skipped';

// ---------------------------------------------------------------------------
// Catálogos `options.*` que el backend pasa al show / form de subida.
// ---------------------------------------------------------------------------

export type DocumentOptions = {
    document_types: EnumOption[];
    statuses: EnumOption[];
    confidentiality_levels: EnumOption[];
    ocr_statuses?: EnumOption[];
};

// ---------------------------------------------------------------------------
// Recursos.
// ---------------------------------------------------------------------------

export type DocumentCaseRef = {
    id: number;
    number: string;
    title?: string | null;
};

export type DocumentClientRef = {
    id: number;
    display_name: string | null;
};

export type DocumentUploaderRef = {
    id: number;
    name: string;
};

/**
 * Metadatos extraídos por el analyzer documental (Anthropic Haiku 4.5).
 * Todos los campos son opcionales — la IA puede no detectarlos.
 */
export type DocumentMetadata = {
    suggested_type?: DocumentType | string | null;
    dates?: Array<string | { value: string; label?: string }>;
    parties?: Array<string | { name: string; role?: string }>;
    amounts?: Array<
        string | number | { value: number | string; concept?: string }
    >;
    [key: string]: unknown;
};

/**
 * Recurso completo enviado por `documents.show`.
 *
 * Algunos campos opcionales (metadata, ocr_text, client, created_at,
 * updated_at) pueden no estar presentes según el endpoint o el rol.
 */
export type DocumentResource = {
    id: number;
    title: string;
    original_filename: string;
    mime_type: string;
    size_bytes: number;
    checksum: string | null;
    document_type: DocumentType;
    status: DocumentStatus;
    confidentiality_level: ConfidentialityLevel;
    effective_confidentiality?: ConfidentialityLevel;
    document_date: string | null;
    ocr_status: OcrStatus;
    ocr_text?: string | null;
    summary?: string | null;
    current_version: number;
    metadata?: DocumentMetadata | null;
    case: DocumentCaseRef | null;
    client?: DocumentClientRef | null;
    uploader: DocumentUploaderRef | null;
    created_at?: string | null;
    updated_at?: string | null;
};

export type DocumentVersionResource = {
    id: number;
    version: number;
    uploaded_by?: { id: number; name: string } | null;
    uploaded_by_name?: string | null;
    mime_type: string;
    size_bytes: number;
    checksum?: string | null;
    change_note: string | null;
    created_at: string | null;
};

/**
 * Permisos sobre un documento concreto, resueltos por el backend.
 */
export type DocumentPermissions = {
    canDownload: boolean;
    canUploadVersion: boolean;
    canDelete: boolean;
};

/**
 * Fila reducida que el ShowController de un expediente debe devolver
 * para alimentar la pestaña Documentos. El backend de Fase 4 todavía
 * envía `documents: []` — al ampliar el ShowController de cases ese
 * mismo controlador deberá devolver estos campos.
 */
export type DocumentSummary = {
    id: number;
    title: string;
    document_type: DocumentType;
    document_date: string | null;
    mime_type: string;
    size_bytes?: number;
    ocr_status: OcrStatus;
    confidentiality_level?: ConfidentialityLevel;
    current_version: number;
    uploader?: { id: number; name: string } | null;
    uploader_name?: string | null;
    created_at: string | null;
    can_download?: boolean;
    can_delete?: boolean;
    can_upload_version?: boolean;
};

/**
 * Permisos a nivel de pestaña Documentos del expediente.
 */
export type DocumentsTabPermissions = {
    canUpload: boolean;
};
