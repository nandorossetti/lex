import { Head, Link, router } from '@inertiajs/react';
import { CalendarDays, Filter, MapPin, Video, X } from 'lucide-react';
import { useMemo, useState } from 'react';
import type { View } from 'react-big-calendar';

import {
    AgendaCalendar,
    toCalendarEvents,
} from '@/components/Calendar/AgendaCalendar';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import type {
    AgendaEvent,
    CalendarEvent,
    CalendarFilters,
    CalendarOptions,
} from '@/types/calendar';

type Props = {
    events: AgendaEvent[];
    filters: CalendarFilters;
    options: CalendarOptions;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Agenda', href: '/agenda' }];

const ALL = '__all__';

function formatDateTime(value: string | null): string {
    if (!value) {
        return '—';
    }

    try {
        return new Date(value).toLocaleString('es-ES', {
            dateStyle: 'medium',
            timeStyle: 'short',
        });
    } catch {
        return value;
    }
}

export default function CalendarIndex({ events, filters, options }: Props) {
    const calendarEvents = useMemo(() => toCalendarEvents(events), [events]);

    const [view, setView] = useState<View>('month');
    const [date, setDate] = useState<Date>(() => new Date());
    const [selectedEvent, setSelectedEvent] = useState<CalendarEvent | null>(
        null,
    );
    const [filterSheetOpen, setFilterSheetOpen] = useState(false);

    const [type, setType] = useState<string>(filters.type ?? '');
    const [status, setStatus] = useState<string>(filters.status ?? '');

    const applyFilters = (next: { type?: string; status?: string }) => {
        const newType = next.type ?? type;
        const newStatus = next.status ?? status;
        router.get(
            '/agenda',
            {
                type: newType || undefined,
                status: newStatus || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const clearFilters = () => {
        setType('');
        setStatus('');
        router.get(
            '/agenda',
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const activeFiltersCount =
        (filters.type ? 1 : 0) + (filters.status ? 1 : 0);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Agenda" />

            <div className="flex flex-col gap-4 px-4 py-4 md:px-6 md:py-6">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <Heading
                        title="Agenda"
                        description="Vistas, juicios, reuniones, plazos y recordatorios."
                    />
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setFilterSheetOpen(true)}
                            aria-label="Filtros de agenda"
                        >
                            <Filter className="mr-1 size-4" />
                            Filtros
                            {activeFiltersCount > 0 && (
                                <Badge
                                    variant="secondary"
                                    className="ml-2 px-1.5"
                                >
                                    {activeFiltersCount}
                                </Badge>
                            )}
                        </Button>
                        {activeFiltersCount > 0 && (
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={clearFilters}
                            >
                                <X className="mr-1 size-4" />
                                Limpiar
                            </Button>
                        )}
                    </div>
                </div>

                {calendarEvents.length === 0 ? (
                    <div className="rounded-md border border-dashed">
                        <EmptyState
                            icon={
                                <CalendarDays className="size-5" aria-hidden />
                            }
                            title={
                                activeFiltersCount > 0
                                    ? 'Sin eventos para los filtros aplicados'
                                    : 'Tu agenda está despejada'
                            }
                            description={
                                activeFiltersCount > 0
                                    ? 'Prueba a quitar el filtro de tipo o estado.'
                                    : 'Aquí aparecerán juicios, vistas, reuniones, llamadas y plazos. Crea un evento desde la ficha del expediente correspondiente.'
                            }
                        />
                    </div>
                ) : (
                    <AgendaCalendar
                        events={calendarEvents}
                        view={view}
                        onView={setView}
                        date={date}
                        onNavigate={setDate}
                        onSelectEvent={setSelectedEvent}
                    />
                )}
            </div>

            {/* Sheet de filtros */}
            <Sheet open={filterSheetOpen} onOpenChange={setFilterSheetOpen}>
                <SheetContent side="right" className="w-full sm:max-w-sm">
                    <SheetHeader>
                        <SheetTitle>Filtrar agenda</SheetTitle>
                        <SheetDescription>
                            Acota los eventos por tipo o estado. Los filtros se
                            aplican en servidor.
                        </SheetDescription>
                    </SheetHeader>
                    <div className="grid gap-4 px-4">
                        <div className="grid gap-2">
                            <label
                                className="text-sm font-medium"
                                htmlFor="filter-type"
                            >
                                Tipo de evento
                            </label>
                            <Select
                                value={type === '' ? ALL : type}
                                onValueChange={(v) => {
                                    const next = v === ALL ? '' : v;
                                    setType(next);
                                    applyFilters({ type: next });
                                }}
                            >
                                <SelectTrigger id="filter-type">
                                    <SelectValue placeholder="Todos" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={ALL}>Todos</SelectItem>
                                    {options.event_types.map((t) => (
                                        <SelectItem
                                            key={t.value}
                                            value={t.value}
                                        >
                                            {t.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="grid gap-2">
                            <label
                                className="text-sm font-medium"
                                htmlFor="filter-status"
                            >
                                Estado
                            </label>
                            <Select
                                value={status === '' ? ALL : status}
                                onValueChange={(v) => {
                                    const next = v === ALL ? '' : v;
                                    setStatus(next);
                                    applyFilters({ status: next });
                                }}
                            >
                                <SelectTrigger id="filter-status">
                                    <SelectValue placeholder="Todos" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={ALL}>Todos</SelectItem>
                                    {options.event_statuses.map((s) => (
                                        <SelectItem
                                            key={s.value}
                                            value={s.value}
                                        >
                                            {s.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                </SheetContent>
            </Sheet>

            {/* Sheet detalle evento */}
            <Sheet
                open={selectedEvent !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setSelectedEvent(null);
                    }
                }}
            >
                <SheetContent side="right" className="w-full sm:max-w-md">
                    {selectedEvent && (
                        <>
                            <SheetHeader>
                                <SheetTitle>
                                    {selectedEvent.resource.title}
                                </SheetTitle>
                                <SheetDescription>
                                    <Badge variant="outline">
                                        {selectedEvent.resource.type_label}
                                    </Badge>{' '}
                                    <Badge variant="secondary">
                                        {selectedEvent.resource.status_label}
                                    </Badge>
                                </SheetDescription>
                            </SheetHeader>

                            <dl className="grid gap-3 px-4 text-sm">
                                <Field label="Inicio">
                                    {formatDateTime(
                                        selectedEvent.resource.starts_at,
                                    )}
                                </Field>
                                <Field label="Fin">
                                    {formatDateTime(
                                        selectedEvent.resource.ends_at,
                                    )}
                                </Field>
                                {selectedEvent.resource.location && (
                                    <Field label="Lugar">
                                        <span className="inline-flex items-center gap-1">
                                            <MapPin
                                                className="size-3.5 text-muted-foreground"
                                                aria-hidden
                                            />
                                            {selectedEvent.resource.location}
                                        </span>
                                    </Field>
                                )}
                                {selectedEvent.resource.meeting_url && (
                                    <Field label="Reunión online">
                                        <a
                                            href={
                                                selectedEvent.resource
                                                    .meeting_url
                                            }
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex items-center gap-1 text-primary underline-offset-4 hover:underline"
                                        >
                                            <Video
                                                className="size-3.5"
                                                aria-hidden
                                            />
                                            Abrir enlace
                                        </a>
                                    </Field>
                                )}
                                {selectedEvent.resource.responsible && (
                                    <Field label="Responsable">
                                        {
                                            selectedEvent.resource.responsible
                                                .name
                                        }
                                    </Field>
                                )}
                                {selectedEvent.resource.case && (
                                    <Field label="Expediente">
                                        <Link
                                            href={`/expedientes/${selectedEvent.resource.case.id}`}
                                            className="text-primary underline-offset-4 hover:underline"
                                        >
                                            {selectedEvent.resource.case.number}
                                            {selectedEvent.resource.case.title
                                                ? ` · ${selectedEvent.resource.case.title}`
                                                : ''}
                                        </Link>
                                    </Field>
                                )}
                            </dl>
                        </>
                    )}
                </SheetContent>
            </Sheet>
        </AppLayout>
    );
}

function Field({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {label}
            </dt>
            <dd className="text-sm">{children}</dd>
        </div>
    );
}
