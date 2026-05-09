/**
 * Catálogos por defecto del módulo Documentos.
 *
 * El backend de la Fase 4 todavía no envía `options.document_types` ni
 * `options.statuses` en `cases/show` ni en `documents/show`. Hasta que el
 * orquestador amplíe esos endpoints, el frontend reproduce los enums PHP
 * (`DocumentTypeEnum::label()`, `DocumentStatus::label()`).
 *
 * Mantén estos arrays en paridad con los enums backend. Si el backend
 * empieza a enviar `options.*`, el frontend prefiere la respuesta del
 * servidor — estas constantes son solo el fallback.
 */

import type { ConfidentialityLevel } from '@/types/cases';
import type { EnumOption } from '@/types/clients';
import type {
    DocumentOptions,
    DocumentStatus,
    DocumentType,
} from '@/types/documents';

export const DEFAULT_DOCUMENT_TYPES: { value: DocumentType; label: string }[] =
    [
        {
            value: 'identificacion_cliente',
            label: 'Identificación del cliente',
        },
        { value: 'hoja_encargo', label: 'Hoja de encargo' },
        { value: 'documentacion_inicial', label: 'Documentación inicial' },
        { value: 'demanda', label: 'Demanda' },
        { value: 'contestacion', label: 'Contestación' },
        { value: 'escrito', label: 'Escrito' },
        { value: 'prueba', label: 'Prueba' },
        { value: 'resolucion', label: 'Resolución' },
        { value: 'sentencia', label: 'Sentencia' },
        { value: 'recurso', label: 'Recurso' },
        { value: 'comunicacion', label: 'Comunicación' },
        { value: 'factura', label: 'Factura' },
        { value: 'justificante_pago', label: 'Justificante de pago' },
        { value: 'apud_acta', label: 'Apud acta' },
        { value: 'otro', label: 'Otro' },
    ];

export const DEFAULT_DOCUMENT_STATUSES: {
    value: DocumentStatus;
    label: string;
}[] = [
    { value: 'borrador', label: 'Borrador' },
    { value: 'final', label: 'Final' },
    { value: 'firmado', label: 'Firmado' },
    { value: 'presentado', label: 'Presentado' },
    { value: 'recibido', label: 'Recibido' },
    { value: 'archivado', label: 'Archivado' },
];

export const DEFAULT_CONFIDENTIALITY_LEVELS: {
    value: ConfidentialityLevel;
    label: string;
}[] = [
    { value: 'normal', label: 'Normal' },
    { value: 'confidencial', label: 'Confidencial' },
    { value: 'muy_confidencial', label: 'Muy confidencial' },
    {
        value: 'especialmente_protegido',
        label: 'Especialmente protegido',
    },
];

/**
 * Combina las `options` que llegan desde Inertia (parciales o completas)
 * con los catálogos por defecto. El backend siempre gana cuando envía la
 * lista; el frontend rellena lo que falte.
 */
export function buildDocumentOptions(
    fromBackend?: Partial<DocumentOptions> | null,
    confidentialityFallback?: EnumOption[],
): DocumentOptions {
    return {
        document_types: fromBackend?.document_types ?? DEFAULT_DOCUMENT_TYPES,
        statuses: fromBackend?.statuses ?? DEFAULT_DOCUMENT_STATUSES,
        confidentiality_levels:
            fromBackend?.confidentiality_levels ??
            confidentialityFallback ??
            DEFAULT_CONFIDENTIALITY_LEVELS,
        ocr_statuses: fromBackend?.ocr_statuses,
    };
}
