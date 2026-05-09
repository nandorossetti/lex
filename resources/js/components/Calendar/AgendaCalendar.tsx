/**
 * Wrapper sobre react-big-calendar con localización en español (date-fns/es)
 * y estilo coherente con el resto del despacho.
 *
 * Decisiones (ADR-0015):
 * - Localizer dateFnsLocalizer con locale `es`.
 * - Vistas: month, week, day, agenda. Default month.
 * - Mensajes en español.
 * - El componente NO consulta backend; recibe `events` ya filtrados.
 *
 * El estilo de eventos por tipo se aplica vía `eventPropGetter`.
 */
import { format, getDay, parse, startOfWeek } from 'date-fns';
import { es } from 'date-fns/locale';
import { useMemo } from 'react';
import { Calendar, dateFnsLocalizer, Views } from 'react-big-calendar';
import type { View } from 'react-big-calendar';

import { cn } from '@/lib/utils';
import type { AgendaEvent, CalendarEvent } from '@/types/calendar';

const locales = { es };

const localizer = dateFnsLocalizer({
    format,
    parse,
    startOfWeek: () => startOfWeek(new Date(), { locale: es, weekStartsOn: 1 }),
    getDay,
    locales,
});

const messages = {
    allDay: 'Todo el día',
    previous: 'Anterior',
    next: 'Siguiente',
    today: 'Hoy',
    month: 'Mes',
    week: 'Semana',
    day: 'Día',
    agenda: 'Agenda',
    date: 'Fecha',
    time: 'Hora',
    event: 'Evento',
    noEventsInRange: 'No hay eventos en este rango.',
    showMore: (count: number) => `+ ${count} más`,
    yesterday: 'Ayer',
    tomorrow: 'Mañana',
    work_week: 'Semana laboral',
};

const formats = {
    weekdayFormat: (date: Date) => format(date, 'EEEE', { locale: es }),
    monthHeaderFormat: (date: Date) =>
        format(date, "LLLL 'de' yyyy", { locale: es }),
    dayHeaderFormat: (date: Date) =>
        format(date, "EEEE d 'de' MMMM", { locale: es }),
    dayRangeHeaderFormat: ({ start, end }: { start: Date; end: Date }) =>
        `${format(start, 'd MMM', { locale: es })} – ${format(end, 'd MMM yyyy', { locale: es })}`,
    agendaHeaderFormat: ({ start, end }: { start: Date; end: Date }) =>
        `${format(start, 'd MMM', { locale: es })} – ${format(end, 'd MMM yyyy', { locale: es })}`,
    agendaDateFormat: (date: Date) => format(date, 'EEE d MMM', { locale: es }),
    agendaTimeFormat: (date: Date) => format(date, 'HH:mm', { locale: es }),
    agendaTimeRangeFormat: ({ start, end }: { start: Date; end: Date }) =>
        `${format(start, 'HH:mm')} – ${format(end, 'HH:mm')}`,
    timeGutterFormat: (date: Date) => format(date, 'HH:mm', { locale: es }),
    eventTimeRangeFormat: ({ start, end }: { start: Date; end: Date }) =>
        `${format(start, 'HH:mm')} – ${format(end, 'HH:mm')}`,
    selectRangeFormat: ({ start, end }: { start: Date; end: Date }) =>
        `${format(start, 'HH:mm')} – ${format(end, 'HH:mm')}`,
};

const TYPE_BG: Record<string, string> = {
    juicio: 'oklch(0.6 0.2 25)',
    vista: 'oklch(0.6 0.18 50)',
    reunion: 'oklch(0.55 0.15 240)',
    llamada: 'oklch(0.6 0.15 200)',
    vencimiento: 'oklch(0.55 0.2 320)',
    plazo_procesal: 'oklch(0.5 0.2 0)',
    recordatorio: 'oklch(0.65 0.15 80)',
    otro: 'oklch(0.55 0.05 270)',
};

export type AgendaCalendarProps = {
    events: CalendarEvent[];
    view: View;
    onView: (view: View) => void;
    date: Date;
    onNavigate: (date: Date) => void;
    onSelectEvent: (event: CalendarEvent) => void;
    className?: string;
};

export function AgendaCalendar({
    events,
    view,
    onView,
    date,
    onNavigate,
    onSelectEvent,
    className,
}: AgendaCalendarProps) {
    const eventPropGetter = useMemo(
        () => (event: CalendarEvent) => {
            const bg = TYPE_BG[event.resource.type] ?? TYPE_BG.otro;

            return {
                style: {
                    backgroundColor: bg,
                    borderColor: bg,
                    color: 'white',
                    fontSize: '0.75rem',
                },
            };
        },
        [],
    );

    return (
        <div
            className={cn(
                'rounded-md border bg-card p-2 text-sm shadow-xs',
                className,
            )}
        >
            <Calendar<CalendarEvent>
                localizer={localizer}
                events={events}
                startAccessor="start"
                endAccessor="end"
                titleAccessor="title"
                culture="es"
                messages={messages}
                formats={formats}
                views={[Views.MONTH, Views.WEEK, Views.DAY, Views.AGENDA]}
                view={view}
                onView={onView}
                date={date}
                onNavigate={onNavigate}
                onSelectEvent={onSelectEvent}
                eventPropGetter={eventPropGetter}
                popup
                style={{ height: '70vh' }}
            />
        </div>
    );
}

/**
 * Convierte el payload backend a la estructura que necesita react-big-calendar.
 * Filtra eventos sin fecha de inicio.
 */
export function toCalendarEvents(events: AgendaEvent[]): CalendarEvent[] {
    return events
        .filter((e): e is AgendaEvent & { starts_at: string } =>
            Boolean(e.starts_at),
        )
        .map((e) => {
            const start = new Date(e.starts_at);
            const end = e.ends_at
                ? new Date(e.ends_at)
                : new Date(start.getTime() + 60 * 60 * 1000);

            return {
                id: e.id,
                title: e.title,
                start,
                end,
                resource: e,
            } satisfies CalendarEvent;
        });
}
