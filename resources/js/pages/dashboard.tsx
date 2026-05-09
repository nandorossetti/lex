import { Head, Link } from '@inertiajs/react';
import { AlertCircle } from 'lucide-react';

import { CasesPerMonthChart } from '@/components/Dashboard/CasesPerMonthChart';
import { InvoicedVsCollectedChart } from '@/components/Dashboard/InvoicedVsCollectedChart';
import { Reveal } from '@/components/reveal';
import { Badge } from '@/components/ui/badge';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

type CaseRef = {
    id: number;
    number: string;
    title: string | null;
};

type CaseByStatus = { status: string; label: string; count: number };
type UpcomingEvent = {
    id: number;
    type: string;
    title: string;
    starts_at: string | null;
    case: CaseRef | null;
};
type PendingTask = {
    id: number;
    title: string;
    status: string;
    priority: string;
    due_at: string | null;
    case: CaseRef | null;
};
type PendingProvision = {
    id: number;
    requested_amount: string;
    received_amount: string;
    requested_at: string | null;
    status: string;
    case: { id: number; number: string } | null;
};
type RecentDocument = {
    id: number;
    title: string;
    document_type: string;
    created_at: string | null;
    case: { id: number; number: string } | null;
};
type RecentCommunication = {
    id: number;
    subject: string | null;
    type: string;
    occurred_at: string | null;
    case: { id: number; number: string } | null;
};

type CasesPerMonthRow = { period: string; label: string; count: number };
type InvoicedVsCollectedRow = {
    period: string;
    label: string;
    invoiced: string;
    collected: string;
};

type Props = {
    cases_by_status: CaseByStatus[];
    upcoming_events: UpcomingEvent[];
    pending_tasks: PendingTask[];
    pending_provisions: PendingProvision[] | null;
    recent_documents: RecentDocument[];
    recent_communications: RecentCommunication[];
    cases_per_month: CasesPerMonthRow[];
    invoiced_vs_collected: InvoicedVsCollectedRow[] | null;
    permissions: {
        canViewFinance: boolean;
        canViewAll: boolean;
    };
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
];

function fmtDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    try {
        return new Date(value).toLocaleString('es-ES');
    } catch {
        return value;
    }
}

export default function Dashboard({
    cases_by_status,
    upcoming_events,
    pending_tasks,
    pending_provisions,
    recent_documents,
    recent_communications,
    cases_per_month,
    invoiced_vs_collected,
    permissions,
}: Props) {
    const totalCases = cases_by_status.reduce((sum, r) => sum + r.count, 0);
    const upcomingTrials = upcoming_events.length;
    const tasksPending = pending_tasks.length;
    const hasCasesSeries = cases_per_month.some((m) => m.count > 0);
    const hasFinanceSeries =
        invoiced_vs_collected !== null &&
        invoiced_vs_collected.some(
            (m) => Number(m.invoiced) > 0 || Number(m.collected) > 0,
        );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-10 p-3 lg:p-8">
                {/* Lead editorial — sin hero metric template */}
                <Reveal as="section" delay={0} className="space-y-4">
                    <p className="text-xs font-medium tracking-[0.18em] text-muted-foreground uppercase">
                        Panel del despacho
                    </p>
                    <h1 className="max-w-3xl text-3xl leading-tight font-semibold tracking-tight text-balance md:text-4xl">
                        {totalCases > 0 ? (
                            <>
                                Tienes{' '}
                                <span className="text-primary">
                                    {totalCases} expediente
                                    {totalCases === 1 ? '' : 's'} activo
                                    {totalCases === 1 ? '' : 's'}
                                </span>
                                .
                                {upcomingTrials > 0 && (
                                    <>
                                        {' '}
                                        {upcomingTrials} vista
                                        {upcomingTrials === 1 ? '' : 's'} en los
                                        próximos 14 días.
                                    </>
                                )}
                                {tasksPending > 0 && (
                                    <>
                                        {' '}
                                        {tasksPending} tarea
                                        {tasksPending === 1 ? '' : 's'} requiere
                                        {tasksPending === 1 ? '' : 'n'} tu
                                        atención.
                                    </>
                                )}
                            </>
                        ) : (
                            <>Sin expedientes activos en este momento.</>
                        )}
                    </h1>

                    {/* Stat strip inline — sin cards */}
                    <dl className="flex flex-wrap items-baseline gap-x-8 gap-y-2 border-t border-border/60 pt-4 text-sm">
                        <StatInline
                            label="Por estado"
                            value={cases_by_status
                                .slice(0, 4)
                                .map((r) => `${r.label} ${r.count}`)
                                .join(' · ')}
                        />
                    </dl>
                </Reveal>

                {/* Charts — sin Card chrome ni iconos */}
                <Reveal
                    as="section"
                    delay={80}
                    className="grid gap-10 lg:grid-cols-2"
                >
                    <ChartBlock
                        title="Aperturas mensuales"
                        meta="Últimos 6 meses"
                    >
                        {hasCasesSeries ? (
                            <CasesPerMonthChart data={cases_per_month} />
                        ) : (
                            <ChartEmpty label="Sin aperturas en este periodo." />
                        )}
                    </ChartBlock>

                    {permissions.canViewFinance && invoiced_vs_collected && (
                        <ChartBlock
                            title="Facturado vs cobrado"
                            meta="Últimos 6 meses · EUR"
                        >
                            {hasFinanceSeries ? (
                                <InvoicedVsCollectedChart
                                    data={invoiced_vs_collected}
                                />
                            ) : (
                                <ChartEmpty label="Sin actividad financiera en este periodo." />
                            )}
                        </ChartBlock>
                    )}
                </Reveal>

                {/* Tablas críticas: agenda + tareas */}
                <Reveal
                    as="section"
                    delay={160}
                    className="grid gap-10 lg:grid-cols-2"
                >
                    <ListBlock
                        title="Próximas vistas"
                        meta="14 días"
                        link={{ href: '/agenda', label: 'Ver agenda completa' }}
                    >
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Cuándo</TableHead>
                                    <TableHead>Tipo</TableHead>
                                    <TableHead>Título</TableHead>
                                    <TableHead>Expediente</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {upcoming_events.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={4}
                                            className="py-6 text-center text-sm text-muted-foreground"
                                        >
                                            Sin vistas en los próximos 14 días.
                                        </TableCell>
                                    </TableRow>
                                )}
                                {upcoming_events.map((e) => (
                                    <TableRow key={e.id}>
                                        <TableCell className="whitespace-nowrap">
                                            {fmtDate(e.starts_at)}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="outline">
                                                {e.type}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="max-w-[20ch] truncate">
                                            {e.title}
                                        </TableCell>
                                        <TableCell>
                                            {e.case ? (
                                                <Link
                                                    href={`/expedientes/${e.case.id}`}
                                                    className="text-sm text-primary underline-offset-4 hover:underline"
                                                >
                                                    {e.case.number}
                                                </Link>
                                            ) : (
                                                '—'
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </ListBlock>

                    <ListBlock
                        title="Tareas pendientes"
                        meta={`${tasksPending} ${tasksPending === 1 ? 'tarea' : 'tareas'}`}
                        link={{ href: '/tareas', label: 'Ver todas' }}
                    >
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Vence</TableHead>
                                    <TableHead>Tarea</TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead>Expediente</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {pending_tasks.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={4}
                                            className="py-6 text-center text-sm text-muted-foreground"
                                        >
                                            Sin tareas pendientes en este
                                            momento.
                                        </TableCell>
                                    </TableRow>
                                )}
                                {pending_tasks.map((t) => (
                                    <TableRow key={t.id}>
                                        <TableCell className="whitespace-nowrap">
                                            {fmtDate(t.due_at)}
                                        </TableCell>
                                        <TableCell className="max-w-[24ch] truncate">
                                            {t.title}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="outline">
                                                {t.status}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
                                            {t.case ? (
                                                <Link
                                                    href={`/expedientes/${t.case.id}`}
                                                    className="text-sm text-primary underline-offset-4 hover:underline"
                                                >
                                                    {t.case.number}
                                                </Link>
                                            ) : (
                                                '—'
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </ListBlock>
                </Reveal>

                {/* Finanzas + Actividad reciente */}
                <Reveal
                    as="section"
                    delay={240}
                    className="grid gap-10 lg:grid-cols-3"
                >
                    {permissions.canViewFinance && pending_provisions && (
                        <ListBlock
                            title="Provisiones pendientes"
                            meta={`${pending_provisions.length}`}
                            link={{
                                href: '/finanzas',
                                label: 'Ver finanzas',
                            }}
                            className="lg:col-span-3"
                        >
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Solicitada</TableHead>
                                        <TableHead className="text-right">
                                            Solicitado
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Recibido
                                        </TableHead>
                                        <TableHead>Expediente</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {pending_provisions.length === 0 && (
                                        <TableRow>
                                            <TableCell
                                                colSpan={4}
                                                className="py-6 text-center text-sm text-muted-foreground"
                                            >
                                                Sin provisiones pendientes de
                                                cobro.
                                            </TableCell>
                                        </TableRow>
                                    )}
                                    {pending_provisions.map((p) => (
                                        <TableRow key={p.id}>
                                            <TableCell className="whitespace-nowrap">
                                                {p.requested_at ?? '—'}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {p.requested_amount} €
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {p.received_amount} €
                                            </TableCell>
                                            <TableCell>
                                                {p.case ? (
                                                    <Link
                                                        href={`/expedientes/${p.case.id}`}
                                                        className="text-sm text-primary underline-offset-4 hover:underline"
                                                    >
                                                        {p.case.number}
                                                    </Link>
                                                ) : (
                                                    '—'
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </ListBlock>
                    )}

                    <ListBlock title="Documentos recientes">
                        {recent_documents.length === 0 ? (
                            <div className="space-y-2">
                                <Skeleton className="h-9 w-full" />
                                <Skeleton className="h-9 w-full" />
                                <Skeleton className="h-9 w-full" />
                                <p className="pt-2 text-xs text-muted-foreground">
                                    Aún no se han subido documentos.
                                </p>
                            </div>
                        ) : (
                            <ul className="divide-y divide-border/60">
                                {recent_documents.map((d) => (
                                    <li
                                        key={d.id}
                                        className="flex items-center justify-between gap-3 py-2 text-sm"
                                    >
                                        <Link
                                            href={`/documentos/${d.id}`}
                                            className="truncate hover:underline"
                                        >
                                            {d.title}
                                        </Link>
                                        <span className="font-mono text-xs whitespace-nowrap text-muted-foreground">
                                            {d.case?.number ?? ''}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </ListBlock>

                    <ListBlock title="Comunicaciones recientes">
                        {recent_communications.length === 0 ? (
                            <div className="space-y-2">
                                <Skeleton className="h-9 w-full" />
                                <Skeleton className="h-9 w-full" />
                                <Skeleton className="h-9 w-full" />
                                <p className="pt-2 text-xs text-muted-foreground">
                                    Aún no se han registrado comunicaciones.
                                </p>
                            </div>
                        ) : (
                            <ul className="divide-y divide-border/60">
                                {recent_communications.map((c) => (
                                    <li
                                        key={c.id}
                                        className="flex items-center justify-between gap-3 py-2 text-sm"
                                    >
                                        <span className="truncate">
                                            {c.subject ?? '(sin asunto)'}
                                        </span>
                                        <span className="font-mono text-xs whitespace-nowrap text-muted-foreground">
                                            {c.case?.number ?? ''}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </ListBlock>

                    <ListBlock title="Por estado">
                        {cases_by_status.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Sin expedientes.
                            </p>
                        ) : (
                            <ul className="divide-y divide-border/60">
                                {cases_by_status.map((r) => (
                                    <li
                                        key={r.status}
                                        className="flex items-center justify-between py-2 text-sm"
                                    >
                                        <span className="text-muted-foreground">
                                            {r.label}
                                        </span>
                                        <span className="font-medium tabular-nums">
                                            {r.count}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </ListBlock>
                </Reveal>

                {!permissions.canViewAll && (
                    <p className="flex items-center gap-2 text-xs text-muted-foreground">
                        <AlertCircle className="size-3" aria-hidden />
                        Esta vista está limitada a tus expedientes asignados.
                    </p>
                )}
            </div>
        </AppLayout>
    );
}

/* ----- Pequeños primitivos editoriales (sin Card chrome) ----- */

function StatInline({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex items-baseline gap-2">
            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {label}
            </dt>
            <dd className="text-sm">{value}</dd>
        </div>
    );
}

function ChartBlock({
    title,
    meta,
    children,
}: {
    title: string;
    meta?: string;
    children: React.ReactNode;
}) {
    return (
        <div className="space-y-3">
            <header className="flex items-baseline justify-between border-b border-border/60 pb-2">
                <h2 className="text-base font-semibold tracking-tight">
                    {title}
                </h2>
                {meta && (
                    <span className="text-xs text-muted-foreground">
                        {meta}
                    </span>
                )}
            </header>
            <div>{children}</div>
        </div>
    );
}

function ListBlock({
    title,
    meta,
    link,
    className,
    children,
}: {
    title: string;
    meta?: string;
    link?: { href: string; label: string };
    className?: string;
    children: React.ReactNode;
}) {
    return (
        <div className={`space-y-3 ${className ?? ''}`}>
            <header className="flex items-baseline justify-between gap-2 border-b border-border/60 pb-2">
                <div className="flex items-baseline gap-2">
                    <h2 className="text-base font-semibold tracking-tight">
                        {title}
                    </h2>
                    {meta && (
                        <span className="text-xs text-muted-foreground">
                            {meta}
                        </span>
                    )}
                </div>
                {link && (
                    <Link
                        href={link.href}
                        className="text-xs text-primary underline-offset-4 hover:underline"
                    >
                        {link.label}
                    </Link>
                )}
            </header>
            <div>{children}</div>
        </div>
    );
}

function ChartEmpty({ label }: { label: string }) {
    return (
        <div className="flex h-[220px] items-center justify-center rounded-md border border-dashed text-xs text-muted-foreground">
            {label}
        </div>
    );
}
