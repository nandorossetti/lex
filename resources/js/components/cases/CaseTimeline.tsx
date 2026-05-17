import { Link } from '@inertiajs/react';
import {
    Archive,
    Banknote,
    CalendarClock,
    CalendarDays,
    CheckSquare,
    FileText,
    FolderOpen,
    FolderX,
    Gavel,
    ListChecks,
    MessageSquare,
    Receipt,
    Scale,
    TrendingDown,
    Wallet
    
} from 'lucide-react';
import type {LucideIcon} from 'lucide-react';
import { useMemo, useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';

export type CaseTimelineType =
    | 'case_opened'
    | 'case_closed'
    | 'case_archived'
    | 'proceeding_admission'
    | 'proceeding_trial'
    | 'proceeding_judgment'
    | 'document'
    | 'communication'
    | 'event'
    | 'task_created'
    | 'task_completed'
    | 'provision'
    | 'payment'
    | 'expense'
    | 'invoice';

export type CaseTimelineItem = {
    id: string;
    type: CaseTimelineType;
    occurred_at: string;
    title: string;
    description?: string | null;
    actor?: { id: number; name: string } | null;
    href?: string | null;
    document_type?: string | null;
    communication_type?: string | null;
    direction?: string | null;
    event_type?: string | null;
    mime_type?: string | null;
    amount?: string | null;
};

type Group =
    | 'expediente'
    | 'judicial'
    | 'documentos'
    | 'comunicaciones'
    | 'agenda'
    | 'tareas'
    | 'economia';

const GROUPS: Array<{ id: Group; label: string }> = [
    { id: 'expediente', label: 'Expediente' },
    { id: 'judicial', label: 'Judicial' },
    { id: 'documentos', label: 'Documentos' },
    { id: 'comunicaciones', label: 'Comunicaciones' },
    { id: 'agenda', label: 'Agenda' },
    { id: 'tareas', label: 'Tareas' },
    { id: 'economia', label: 'Economía' },
];

// Metadatos por tipo. Tonos pensados para tener contraste suficiente sobre
// fondo claro/oscuro sin caer en neón. Cada familia comparte color para
// que el ojo agrupe rápido (judicial = azul, agenda = ámbar, etc.).
const TYPE_META: Record<
    CaseTimelineType,
    {
        label: string;
        icon: LucideIcon;
        dotClass: string;
        group: Group;
    }
> = {
    case_opened: {
        label: 'Apertura',
        icon: FolderOpen,
        dotClass: 'bg-primary/15 text-primary ring-primary/30',
        group: 'expediente',
    },
    case_closed: {
        label: 'Cierre',
        icon: FolderX,
        dotClass:
            'bg-muted text-foreground ring-border',
        group: 'expediente',
    },
    case_archived: {
        label: 'Archivo',
        icon: Archive,
        dotClass:
            'bg-muted text-muted-foreground ring-border',
        group: 'expediente',
    },
    proceeding_admission: {
        label: 'Admisión',
        icon: Gavel,
        dotClass:
            'bg-blue-500/10 text-blue-700 ring-blue-500/30 dark:text-blue-300',
        group: 'judicial',
    },
    proceeding_trial: {
        label: 'Vista / juicio',
        icon: CalendarClock,
        dotClass:
            'bg-amber-500/10 text-amber-700 ring-amber-500/30 dark:text-amber-300',
        group: 'judicial',
    },
    proceeding_judgment: {
        label: 'Sentencia',
        icon: Scale,
        dotClass:
            'bg-emerald-500/10 text-emerald-700 ring-emerald-500/30 dark:text-emerald-300',
        group: 'judicial',
    },
    document: {
        label: 'Documento',
        icon: FileText,
        dotClass:
            'bg-sky-500/10 text-sky-700 ring-sky-500/30 dark:text-sky-300',
        group: 'documentos',
    },
    communication: {
        label: 'Comunicación',
        icon: MessageSquare,
        dotClass:
            'bg-violet-500/10 text-violet-700 ring-violet-500/30 dark:text-violet-300',
        group: 'comunicaciones',
    },
    event: {
        label: 'Agenda',
        icon: CalendarDays,
        dotClass:
            'bg-orange-500/10 text-orange-700 ring-orange-500/30 dark:text-orange-300',
        group: 'agenda',
    },
    task_created: {
        label: 'Tarea creada',
        icon: ListChecks,
        dotClass:
            'bg-fuchsia-500/10 text-fuchsia-700 ring-fuchsia-500/30 dark:text-fuchsia-300',
        group: 'tareas',
    },
    task_completed: {
        label: 'Tarea completada',
        icon: CheckSquare,
        dotClass:
            'bg-green-500/10 text-green-700 ring-green-500/30 dark:text-green-300',
        group: 'tareas',
    },
    provision: {
        label: 'Provisión',
        icon: Wallet,
        dotClass:
            'bg-teal-500/10 text-teal-700 ring-teal-500/30 dark:text-teal-300',
        group: 'economia',
    },
    payment: {
        label: 'Pago',
        icon: Banknote,
        dotClass:
            'bg-teal-500/10 text-teal-700 ring-teal-500/30 dark:text-teal-300',
        group: 'economia',
    },
    expense: {
        label: 'Gasto',
        icon: TrendingDown,
        dotClass:
            'bg-rose-500/10 text-rose-700 ring-rose-500/30 dark:text-rose-300',
        group: 'economia',
    },
    invoice: {
        label: 'Factura',
        icon: Receipt,
        dotClass:
            'bg-teal-500/10 text-teal-700 ring-teal-500/30 dark:text-teal-300',
        group: 'economia',
    },
};

const MONTH_FORMATTER = new Intl.DateTimeFormat('es-ES', {
    month: 'long',
    year: 'numeric',
});

const DATE_FORMATTER = new Intl.DateTimeFormat('es-ES', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
});

const TIME_FORMATTER = new Intl.DateTimeFormat('es-ES', {
    hour: '2-digit',
    minute: '2-digit',
});

function monthKey(iso: string): string {
    const d = new Date(iso);

    if (Number.isNaN(d.getTime())) {
        return 'sin-fecha';
    }

    return `${d.getFullYear()}-${(d.getMonth() + 1).toString().padStart(2, '0')}`;
}

function monthLabel(iso: string): string {
    const d = new Date(iso);

    if (Number.isNaN(d.getTime())) {
        return 'Sin fecha';
    }

    const raw = MONTH_FORMATTER.format(d);

    return raw.charAt(0).toUpperCase() + raw.slice(1);
}

function formatDate(iso: string): string {
    const d = new Date(iso);

    if (Number.isNaN(d.getTime())) {
        return '—';
    }

    return DATE_FORMATTER.format(d);
}

function formatTime(iso: string): string | null {
    const d = new Date(iso);

    if (Number.isNaN(d.getTime())) {
        return null;
    }

    // Si la hora es 00:00 asumimos que es solo fecha (e.g. document_date
    // sin tiempo, hitos procesales) y no la pintamos — evita ruido visual.
    if (d.getHours() === 0 && d.getMinutes() === 0) {
        return null;
    }

    return TIME_FORMATTER.format(d);
}

function formatAmount(raw: string | null | undefined): string | null {
    if (raw == null || raw === '') {
        return null;
    }

    const n = Number(raw);

    if (Number.isNaN(n)) {
        return null;
    }

    return new Intl.NumberFormat('es-ES', {
        style: 'currency',
        currency: 'EUR',
        minimumFractionDigits: 2,
    }).format(n);
}

type Props = {
    items: CaseTimelineItem[];
};

export function CaseTimeline({ items }: Props) {
    // Contador por grupo: alimenta los chips de filtro con su número real
    // de items, para que el abogado vea de un vistazo cuánto pasa en cada
    // categoría sin tener que filtrar a ciegas.
    const groupCounts = useMemo(() => {
        const counts: Record<Group, number> = {
            expediente: 0,
            judicial: 0,
            documentos: 0,
            comunicaciones: 0,
            agenda: 0,
            tareas: 0,
            economia: 0,
        };

        for (const item of items) {
            const meta = TYPE_META[item.type];

            if (meta) {
                counts[meta.group] += 1;
            }
        }

        return counts;
    }, [items]);

    // Filtros: por defecto todos activos. Toggle por grupo.
    const [activeGroups, setActiveGroups] = useState<Set<Group>>(
        () => new Set(GROUPS.map((g) => g.id)),
    );

    const toggleGroup = (g: Group) => {
        setActiveGroups((prev) => {
            const next = new Set(prev);

            if (next.has(g)) {
                next.delete(g);
            } else {
                next.add(g);
            }

            // Si dejamos vacío, volvemos a "todos" — sin filtros no hay
            // nada que mostrar y un cero absoluto no aporta. Es la misma
            // semántica que Gmail/Inertia: deselect-all = all.
            if (next.size === 0) {
                return new Set(GROUPS.map((x) => x.id));
            }

            return next;
        });
    };

    const allActive = activeGroups.size === GROUPS.length;

    const filtered = useMemo(
        () =>
            items.filter((item) => {
                const meta = TYPE_META[item.type];

                if (!meta) {
                    return false;
                }

                return activeGroups.has(meta.group);
            }),
        [items, activeGroups],
    );

    // Agrupado por mes para introducir respiración visual y permitir un
    // escaneo rápido — "qué pasó en marzo, qué pasó en febrero…".
    const grouped = useMemo(() => {
        const map = new Map<
            string,
            { label: string; items: CaseTimelineItem[] }
        >();

        for (const item of filtered) {
            const key = monthKey(item.occurred_at);
            const existing = map.get(key);

            if (existing) {
                existing.items.push(item);
            } else {
                map.set(key, {
                    label: monthLabel(item.occurred_at),
                    items: [item],
                });
            }
        }

        return Array.from(map.entries());
    }, [filtered]);

    if (items.length === 0) {
        return (
            <Card>
                <CardContent className="flex flex-col items-center gap-2 py-12 text-center">
                    <CalendarDays
                        className="size-8 text-muted-foreground/60"
                        aria-hidden
                    />
                    <p className="text-sm font-medium">
                        Aún no hay actuaciones en este expediente
                    </p>
                    <p className="max-w-md text-xs text-muted-foreground">
                        Cuando subas documentos, registres comunicaciones o
                        crees tareas, aparecerán aquí en orden cronológico.
                    </p>
                </CardContent>
            </Card>
        );
    }

    return (
        <div className="space-y-6">
            {/* Filtros por familia. Click toggle. Si todo queda
                deseleccionado, volvemos a "todos" automáticamente. */}
            <div className="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    onClick={() =>
                        setActiveGroups(new Set(GROUPS.map((g) => g.id)))
                    }
                    className={`rounded-full border px-3 py-1 text-xs font-medium transition-colors ${
                        allActive
                            ? 'border-foreground bg-foreground text-background'
                            : 'border-border bg-background text-muted-foreground hover:text-foreground'
                    }`}
                >
                    Todo
                    <span className="ml-1.5 opacity-70">{items.length}</span>
                </button>
                {GROUPS.map((g) => {
                    const active = activeGroups.has(g.id) && !allActive;
                    const count = groupCounts[g.id];

                    if (count === 0) {
                        return null;
                    }

                    return (
                        <button
                            key={g.id}
                            type="button"
                            onClick={() => toggleGroup(g.id)}
                            className={`rounded-full border px-3 py-1 text-xs font-medium transition-colors ${
                                active
                                    ? 'border-foreground bg-foreground text-background'
                                    : 'border-border bg-background text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            {g.label}
                            <span className="ml-1.5 opacity-70">{count}</span>
                        </button>
                    );
                })}
            </div>

            {filtered.length === 0 ? (
                <Card>
                    <CardContent className="py-8 text-center text-sm text-muted-foreground">
                        Ningún evento coincide con los filtros activos.
                    </CardContent>
                </Card>
            ) : (
                <div className="space-y-8">
                    {grouped.map(([key, { label, items: monthItems }]) => (
                        <section key={key} className="space-y-3">
                            <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                {label}
                            </h3>
                            <ol className="relative space-y-3 border-l border-border pl-6">
                                {monthItems.map((item) => (
                                    <TimelineRow key={item.id} item={item} />
                                ))}
                            </ol>
                        </section>
                    ))}
                </div>
            )}
        </div>
    );
}

function TimelineRow({ item }: { item: CaseTimelineItem }) {
    const meta = TYPE_META[item.type];
    const Icon = meta.icon;
    const time = formatTime(item.occurred_at);
    const amount = formatAmount(item.amount);

    const card = (
        <div className="flex-1 rounded-md border border-border bg-card px-4 py-3 transition-colors group-hover:border-foreground/20">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0 flex-1">
                    <p className="text-sm font-medium leading-snug break-words">
                        {item.title}
                    </p>
                    {item.description && (
                        <p className="mt-1 text-xs text-muted-foreground line-clamp-3">
                            {item.description}
                        </p>
                    )}
                </div>
                <div className="flex shrink-0 flex-col items-end gap-1">
                    <Badge variant="outline" className="text-xs">
                        {meta.label}
                    </Badge>
                    {amount && (
                        <span className="text-xs font-semibold tabular-nums">
                            {amount}
                        </span>
                    )}
                </div>
            </div>
            <div className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                <time dateTime={item.occurred_at}>
                    {formatDate(item.occurred_at)}
                    {time && (
                        <span className="ml-1 text-muted-foreground/70">
                            · {time}
                        </span>
                    )}
                </time>
                {item.actor && (
                    <span>· {item.actor.name}</span>
                )}
                {item.document_type && (
                    <span>· {item.document_type}</span>
                )}
                {item.communication_type && (
                    <span>
                        · {item.communication_type}
                        {item.direction === 'incoming'
                            ? ' (entrante)'
                            : item.direction === 'outgoing'
                              ? ' (saliente)'
                              : ''}
                    </span>
                )}
                {item.event_type && <span>· {item.event_type}</span>}
            </div>
        </div>
    );

    return (
        <li className="group relative flex gap-4">
            {/* Bullet absolutamente posicionado sobre la línea vertical
                (la línea vive en el `border-l` del <ol>). El -left-9
                centra el círculo de 24px sobre el border. */}
            <span
                aria-hidden
                className={`absolute -left-9 mt-1 flex size-6 items-center justify-center rounded-full ring-4 ring-background ${meta.dotClass}`}
            >
                <Icon className="size-3.5" />
            </span>
            {item.href ? (
                <Link href={item.href} className="flex flex-1">
                    {card}
                </Link>
            ) : (
                card
            )}
        </li>
    );
}
