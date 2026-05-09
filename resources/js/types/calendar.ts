/**
 * Tipos del módulo Agenda (Fase 6).
 *
 * El backend (`Calendar/IndexController`) envía estos campos. Los strings de
 * fecha siempre vienen en formato ISO 8601. Los enums coinciden con
 * `App\Enums\EventType` y `App\Enums\EventStatus` en backend.
 */

import type { EnumOption } from '@/types/clients';

export type EventType =
    | 'juicio'
    | 'vista'
    | 'reunion'
    | 'llamada'
    | 'vencimiento'
    | 'plazo_procesal'
    | 'recordatorio'
    | 'otro';

export type EventStatus =
    | 'programado'
    | 'confirmado'
    | 'en_curso'
    | 'finalizado'
    | 'cancelado'
    | 'aplazado';

export type AgendaCaseRef = {
    id: number;
    number: string;
    title: string | null;
};

export type AgendaResponsibleRef = {
    id: number;
    name: string;
};

/** Estructura tal cual la envía el backend en `events` (calendar/index). */
export type AgendaEvent = {
    id: number;
    type: string;
    type_label: string;
    title: string;
    starts_at: string | null;
    ends_at: string | null;
    status: string;
    status_label: string;
    location: string | null;
    meeting_url: string | null;
    case: AgendaCaseRef | null;
    responsible: AgendaResponsibleRef | null;
};

/** Lo que necesita react-big-calendar para renderizar. */
export type CalendarEvent = {
    id: number;
    title: string;
    start: Date;
    end: Date;
    resource: AgendaEvent;
};

export type CalendarOptions = {
    event_types: EnumOption[];
    event_statuses: EnumOption[];
};

export type CalendarFilters = {
    type: string | null;
    status: string | null;
};

export type CalendarViewMode = 'month' | 'week' | 'day' | 'agenda';
