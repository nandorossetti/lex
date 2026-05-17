/**
 * Tipos de dominio del módulo Comunicaciones (Fase 5).
 *
 * Mantienen paridad con los enums PHP `CommunicationType`,
 * `CommunicationDirection`, `CommunicationVisibility`.
 */

import type { EnumOption } from '@/types/clients';

export type CommunicationType =
    | 'llamada'
    | 'email'
    | 'reunion'
    | 'whatsapp'
    | 'burofax'
    | 'carta'
    | 'videollamada'
    | 'comparecencia'
    | 'nota_interna'
    | 'otro';

export type CommunicationDirection = 'entrante' | 'saliente' | 'interna';

export type CommunicationVisibility = 'interna' | 'cliente' | 'confidencial';

export type CommunicationUserRef = {
    id: number;
    name: string;
};

export type CommunicationContactRef = {
    id: number;
    name: string;
};

export type CommunicationAttachmentRef = {
    id: number;
    title: string;
    mime_type: string;
    can_download?: boolean;
};

export type CommunicationResource = {
    id: number;
    type: CommunicationType;
    type_label: string;
    direction: CommunicationDirection;
    visibility: CommunicationVisibility;
    occurred_at: string | null;
    subject: string | null;
    summary: string | null;
    body_html: string | null;
    next_action: string | null;
    user: CommunicationUserRef | null;
    contact: CommunicationContactRef | null;
    attachments: CommunicationAttachmentRef[];
    can_edit: boolean;
    can_delete: boolean;
};

export type CommunicationOptions = {
    communication_types: EnumOption[];
    communication_directions: EnumOption[];
    communication_visibilities: EnumOption[];
};

export type CommunicationsTabPermissions = {
    canCreate: boolean;
};
