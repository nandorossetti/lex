import { Head, Link, router } from '@inertiajs/react';
import { AlertCircle, Filter, X } from 'lucide-react';
import { useState } from 'react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    Legend,
    Line,
    LineChart,
    Pie,
    PieChart,
    XAxis,
    YAxis,
} from 'recharts';

import { Reveal } from '@/components/reveal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    ChartContainer,
    ChartLegend,
    ChartLegendContent,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';
import { DateRangePicker } from '@/components/ui/date-picker';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import AppLayout from '@/layouts/app-layout';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

type CaseRef = { id: number; number: string; title?: string | null };

type RowByStatus = {
    status: string;
    label: string;
    count: number;
};
type RowByLegalArea = {
    legal_area: string;
    label: string;
    count: number;
};
type RowByResponsible = {
    responsible_user_id: number;
    name: string;
    count: number;
};
type RowMonthlyCases = {
    month: string;
    label: string;
    opened: number;
    closed: number;
};
type RowMonthlyFinance = {
    month: string;
    label: string;
    invoiced: string;
    collected: string;
};
type RowTopClient = {
    client_id: number;
    name: string;
    total: string;
    invoices_count: number;
};
type RowStaleCase = {
    id: number;
    number: string;
    title: string;
    status: string;
    status_label: string;
    legal_area: string;
    days_since_update: number;
};
type RowTrial = {
    id: number;
    title: string;
    starts_at: string | null;
    case: CaseRef | null;
};
type RowTask = {
    id: number;
    title: string;
    due_at: string | null;
    days_overdue?: number;
    assignee: { id: number; name: string } | null;
    case: CaseRef | null;
};
type RowProvision = {
    id: number;
    requested_amount: string;
    received_amount: string;
    requested_at: string | null;
    concept: string | null;
    status: string;
    case: { id: number; number: string } | null;
};
type RowRecentDoc = {
    id: number;
    title: string;
    document_type: string;
    created_at: string | null;
    case: { id: number; number: string } | null;
};
type RowRecentComm = {
    id: number;
    subject: string | null;
    type: string;
    occurred_at: string | null;
    case: { id: number; number: string } | null;
};

type Kpis = {
    active_cases: number;
    opened_in_range: number;
    closed_in_range: number;
    upcoming_trials: number;
    overdue_tasks: number;
    critical_deadlines_7d: number;
    invoiced_open_total?: string;
    collected_in_range?: string;
    collected_count_in_range?: number;
    provisions_pending_total?: string;
};

type Props = {
    filters: { from: string; to: string; legal_area: string };
    options: { legal_areas: { value: string; label: string }[] };
    kpis: Kpis;
    cases_by_status: RowByStatus[];
    cases_by_legal_area: RowByLegalArea[];
    cases_by_responsible: RowByResponsible[];
    monthly_cases: RowMonthlyCases[];
    monthly_finance: RowMonthlyFinance[] | null;
    top_clients: RowTopClient[] | null;
    upcoming_trials: RowTrial[];
    critical_deadlines: RowTask[];
    overdue_tasks: RowTask[];
    stale_cases: RowStaleCase[];
    pending_provisions: RowProvision[] | null;
    recent_documents: RowRecentDoc[];
    recent_communications: RowRecentComm[];
    permissions: { canViewFinance: boolean; canViewAll: boolean };
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
];

const ALL = '__all__';

const PIE_COLORS = [
    'var(--chart-1)',
    'var(--chart-2)',
    'var(--chart-3)',
    'var(--chart-4)',
    'var(--chart-5)',
    'oklch(0.55 0.15 200)',
    'oklch(0.7 0.18 130)',
    'oklch(0.6 0.2 30)',
    'oklch(0.5 0.18 280)',
    'oklch(0.65 0.15 60)',
];

const eurFmt = new Intl.NumberFormat('es-ES', {
    style: 'currency',
    currency: 'EUR',
    maximumFractionDigits: 0,
});
const eurFmtFull = new Intl.NumberFormat('es-ES', {
    style: 'currency',
    currency: 'EUR',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

function fmtMoney(value: string | number | undefined, full = false): string {
    if (value === undefined || value === null) {
return '—';
}

    const n = typeof value === 'string' ? Number.parseFloat(value) : value;

    return Number.isNaN(n) ? '—' : (full ? eurFmtFull : eurFmt).format(n);
}

function fmtDate(value: string | null | undefined): string {
    if (!value) {
return '—';
}

    try {
        return new Date(value).toLocaleDateString('es-ES');
    } catch {
        return value;
    }
}

function fmtDateTime(value: string | null | undefined): string {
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
    filters,
    options,
    kpis,
    cases_by_status,
    cases_by_legal_area,
    cases_by_responsible,
    monthly_cases,
    monthly_finance,
    top_clients,
    upcoming_trials,
    critical_deadlines,
    overdue_tasks,
    stale_cases,
    pending_provisions,
    recent_documents,
    recent_communications,
    permissions,
}: Props) {
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [legalArea, setLegalArea] = useState(filters.legal_area);

    const reload = (next: {
        from?: string;
        to?: string;
        legal_area?: string;
    }) => {
        router.get(
            '/dashboard',
            {
                from: next.from || undefined,
                to: next.to || undefined,
                legal_area: next.legal_area || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const reset = () => {
        setFrom('');
        setTo('');
        setLegalArea('');
        router.get(
            '/dashboard',
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const hasActiveFilters =
        Boolean(filters.legal_area) ||
        Boolean(filters.from) ||
        Boolean(filters.to);

    const netFlow =
        permissions.canViewFinance && kpis.invoiced_open_total !== undefined
            ? Number.parseFloat(kpis.collected_in_range ?? '0') -
              Number.parseFloat(kpis.invoiced_open_total ?? '0')
            : null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex flex-col gap-10 p-3 lg:p-8">
                {/* Lead editorial */}
                <Reveal as="section" delay={0} className="space-y-3">
                    <p className="text-xs font-medium tracking-[0.18em] text-muted-foreground uppercase">
                        Panel del despacho
                    </p>
                    <h1 className="max-w-3xl text-3xl leading-tight font-semibold tracking-tight text-balance md:text-4xl">
                        {kpis.active_cases > 0 ? (
                            <>
                                Tienes{' '}
                                <span className="text-primary">
                                    {kpis.active_cases} expediente
                                    {kpis.active_cases === 1 ? '' : 's'} activo
                                    {kpis.active_cases === 1 ? '' : 's'}
                                </span>
                                .
                                {kpis.upcoming_trials > 0 && (
                                    <>
                                        {' '}
                                        {kpis.upcoming_trials} vista
                                        {kpis.upcoming_trials === 1
                                            ? ''
                                            : 's'}{' '}
                                        en los próximos 30 días.
                                    </>
                                )}
                                {kpis.overdue_tasks > 0 && (
                                    <>
                                        {' '}
                                        {kpis.overdue_tasks} tarea
                                        {kpis.overdue_tasks === 1
                                            ? ''
                                            : 's'}{' '}
                                        vencida
                                        {kpis.overdue_tasks === 1
                                            ? ''
                                            : 's'}{' '}
                                        requiere
                                        {kpis.overdue_tasks === 1
                                            ? ''
                                            : 'n'}{' '}
                                        atención.
                                    </>
                                )}
                            </>
                        ) : (
                            <>Sin expedientes activos en este momento.</>
                        )}
                    </h1>
                    {!permissions.canViewAll && (
                        <p className="flex items-center gap-2 text-xs text-muted-foreground">
                            <AlertCircle className="size-3" aria-hidden />
                            Vista limitada a tus expedientes asignados.
                        </p>
                    )}
                </Reveal>

                {/* Filtros */}
                <Reveal
                    as="div"
                    delay={40}
                    className="flex flex-wrap items-end gap-3 border-y border-border/60 py-4"
                >
                    <DateRangePicker
                        value={{ from, to }}
                        onChange={({ from: f, to: t }) => {
                            setFrom(f);
                            setTo(t);
                            reload({ from: f, to: t, legal_area: legalArea });
                        }}
                        placeholder="Rango de fechas"
                    />

                    <div className="grid gap-1">
                        <Label
                            htmlFor="filter-legal-area"
                            className="text-xs text-muted-foreground"
                        >
                            Materia
                        </Label>
                        <Select
                            value={legalArea === '' ? ALL : legalArea}
                            onValueChange={(v) => {
                                const next = v === ALL ? '' : v;
                                setLegalArea(next);
                                reload({ from, to, legal_area: next });
                            }}
                        >
                            <SelectTrigger
                                id="filter-legal-area"
                                className="w-44"
                            >
                                <SelectValue placeholder="Todas" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>Todas</SelectItem>
                                {options.legal_areas.map((a) => (
                                    <SelectItem key={a.value} value={a.value}>
                                        {a.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>

                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() =>
                            reload({ from, to, legal_area: legalArea })
                        }
                    >
                        <Filter className="mr-1 size-4" aria-hidden />
                        Aplicar
                    </Button>

                    {hasActiveFilters && (
                        <Button size="sm" variant="ghost" onClick={reset}>
                            <X className="mr-1 size-4" aria-hidden />
                            Limpiar
                        </Button>
                    )}
                </Reveal>

                {/* KPI hero + strip operativo */}
                <Reveal
                    as="section"
                    delay={80}
                    className="grid gap-8 lg:grid-cols-[auto_1fr] lg:items-end"
                >
                    <div>
                        <p className="text-xs font-medium tracking-[0.18em] text-muted-foreground uppercase">
                            Expedientes activos
                        </p>
                        <p className="mt-1 text-5xl leading-none font-semibold tracking-tight tabular-nums">
                            {kpis.active_cases}
                        </p>
                    </div>

                    <dl className="grid grid-cols-2 gap-x-8 gap-y-4 text-sm md:grid-cols-3 lg:grid-cols-5 lg:justify-end">
                        <StatInline
                            label="Aperturas en rango"
                            value={kpis.opened_in_range}
                        />
                        <StatInline
                            label="Cierres en rango"
                            value={kpis.closed_in_range}
                        />
                        <StatInline
                            label="Próximas vistas · 30d"
                            value={kpis.upcoming_trials}
                            tone={
                                kpis.upcoming_trials > 0
                                    ? 'attention'
                                    : undefined
                            }
                        />
                        <StatInline
                            label="Plazos · 7d"
                            value={kpis.critical_deadlines_7d}
                            tone={
                                kpis.critical_deadlines_7d > 0
                                    ? 'warning'
                                    : undefined
                            }
                        />
                        <StatInline
                            label="Tareas vencidas"
                            value={kpis.overdue_tasks}
                            tone={
                                kpis.overdue_tasks > 0 ? 'danger' : undefined
                            }
                        />
                    </dl>
                </Reveal>

                {/* Strip financiero */}
                {permissions.canViewFinance && (
                    <Reveal
                        as="dl"
                        delay={120}
                        className="grid grid-cols-2 gap-x-8 gap-y-4 border-y border-border/60 py-6 text-sm md:grid-cols-4"
                    >
                        <StatInline
                            label="Cartera pendiente"
                            value={fmtMoney(kpis.invoiced_open_total)}
                            sub="Facturas emitidas no anuladas"
                            big
                        />
                        <StatInline
                            label="Cobrado en rango"
                            value={fmtMoney(kpis.collected_in_range)}
                            sub={`${kpis.collected_count_in_range ?? 0} pagos`}
                            big
                        />
                        <StatInline
                            label="Provisiones pendientes"
                            value={fmtMoney(kpis.provisions_pending_total)}
                            sub="Solicitado − recibido"
                            big
                        />
                        <StatInline
                            label="Cobrado − cartera"
                            value={
                                netFlow !== null
                                    ? fmtMoney(String(netFlow))
                                    : '—'
                            }
                            sub="Delta del rango"
                            big
                            tone={
                                netFlow !== null && netFlow < 0
                                    ? 'danger'
                                    : undefined
                            }
                        />
                    </Reveal>
                )}

                {/* TABS — secciones agrupadas */}
                <Reveal as="div" delay={160}>
                    <Tabs defaultValue="resumen" className="w-full">
                        <TabsList className="w-full justify-start">
                            <TabsTrigger value="resumen">Resumen</TabsTrigger>
                            <TabsTrigger value="operacion">
                                Operación
                            </TabsTrigger>
                            {permissions.canViewFinance && (
                                <TabsTrigger value="finanzas">
                                    Finanzas
                                </TabsTrigger>
                            )}
                            <TabsTrigger value="actividad">
                                Actividad
                            </TabsTrigger>
                        </TabsList>

                        {/* RESUMEN — vencimientos críticos */}
                        <TabsContent
                            value="resumen"
                            className="mt-6 space-y-10"
                        >
                            <section className="grid gap-10 lg:grid-cols-2">
                                <ListBlock
                                    title="Próximas vistas"
                                    meta="30 días"
                                    link={{
                                        href: '/agenda',
                                        label: 'Ver agenda completa',
                                    }}
                                >
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>Cuándo</TableHead>
                                                <TableHead>Título</TableHead>
                                                <TableHead>
                                                    Expediente
                                                </TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {upcoming_trials.length === 0 && (
                                                <TableRow>
                                                    <TableCell
                                                        colSpan={3}
                                                        className="py-6 text-center text-sm text-muted-foreground"
                                                    >
                                                        Sin juicios
                                                        programados.
                                                    </TableCell>
                                                </TableRow>
                                            )}
                                            {upcoming_trials.map((e) => (
                                                <TableRow key={e.id}>
                                                    <TableCell className="whitespace-nowrap">
                                                        {fmtDate(e.starts_at)}
                                                    </TableCell>
                                                    <TableCell className="max-w-[20ch] truncate">
                                                        {e.title}
                                                    </TableCell>
                                                    <TableCell className="font-mono text-sm">
                                                        {e.case ? (
                                                            <Link
                                                                href={`/expedientes/${e.case.id}`}
                                                                className="hover:underline"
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
                                    title="Tareas vencidas"
                                    meta={`${overdue_tasks.length}`}
                                    link={{
                                        href: '/tareas',
                                        label: 'Ver tareas',
                                    }}
                                >
                                    {overdue_tasks.length === 0 ? (
                                        <p className="py-6 text-center text-sm text-muted-foreground">
                                            Sin tareas vencidas. Buen trabajo.
                                        </p>
                                    ) : (
                                        <TaskTable
                                            tasks={overdue_tasks}
                                            highlightOverdue
                                        />
                                    )}
                                </ListBlock>
                            </section>

                            <section>
                                <ListBlock
                                    title="Plazos críticos"
                                    meta="15 días"
                                    link={{
                                        href: '/tareas',
                                        label: 'Ver tareas',
                                    }}
                                >
                                    {critical_deadlines.length === 0 ? (
                                        <p className="py-6 text-center text-sm text-muted-foreground">
                                            Sin plazos críticos.
                                        </p>
                                    ) : (
                                        <TaskTable tasks={critical_deadlines} />
                                    )}
                                </ListBlock>
                            </section>
                        </TabsContent>

                        {/* OPERACIÓN — flujo y distribución del trabajo */}
                        <TabsContent
                            value="operacion"
                            className="mt-6 space-y-10"
                        >
                            <ChartBlock
                                title="Aperturas y cierres por mes"
                                meta="Últimos 12 meses"
                            >
                                <MonthlyCasesChart data={monthly_cases} />
                            </ChartBlock>

                            <section className="grid gap-10 lg:grid-cols-2">
                                <ChartBlock title="Distribución por estado">
                                    <CasesByStatusChart
                                        data={cases_by_status}
                                    />
                                </ChartBlock>

                                <ChartBlock title="Distribución por materia">
                                    <CasesByLegalAreaChart
                                        data={cases_by_legal_area}
                                    />
                                </ChartBlock>
                            </section>

                            {cases_by_responsible.length > 0 && (
                                <ChartBlock
                                    title="Carga por responsable"
                                    meta="Top 20 abogados por expedientes activos"
                                >
                                    <CasesByResponsibleChart
                                        data={cases_by_responsible}
                                    />
                                </ChartBlock>
                            )}

                            <ListBlock
                                title="Expedientes sin movimiento"
                                meta="60+ días"
                            >
                                {stale_cases.length === 0 ? (
                                    <p className="py-6 text-center text-sm text-muted-foreground">
                                        Todo al día.
                                    </p>
                                ) : (
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>Nº</TableHead>
                                                <TableHead>Asunto</TableHead>
                                                <TableHead>Estado</TableHead>
                                                <TableHead className="text-right">
                                                    Días
                                                </TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {stale_cases.map((c) => (
                                                <TableRow key={c.id}>
                                                    <TableCell className="font-mono text-sm">
                                                        <Link
                                                            href={`/expedientes/${c.id}`}
                                                            className="hover:underline"
                                                        >
                                                            {c.number}
                                                        </Link>
                                                    </TableCell>
                                                    <TableCell className="max-w-[24ch] truncate">
                                                        {c.title}
                                                    </TableCell>
                                                    <TableCell>
                                                        <Badge variant="outline">
                                                            {c.status_label}
                                                        </Badge>
                                                    </TableCell>
                                                    <TableCell className="text-right tabular-nums">
                                                        {c.days_since_update}
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                )}
                            </ListBlock>
                        </TabsContent>

                        {/* FINANZAS — solo si canViewFinance */}
                        {permissions.canViewFinance && (
                            <TabsContent
                                value="finanzas"
                                className="mt-6 space-y-10"
                            >
                                {monthly_finance && (
                                    <ChartBlock
                                        title="Facturado vs cobrado"
                                        meta="Últimos 12 meses · EUR"
                                    >
                                        <MonthlyFinanceChart
                                            data={monthly_finance}
                                        />
                                    </ChartBlock>
                                )}

                                <section className="grid gap-10 lg:grid-cols-2">
                                    {top_clients && top_clients.length > 0 && (
                                        <ListBlock
                                            title="Top clientes facturados"
                                            meta="En el rango"
                                            link={{
                                                href: '/finanzas',
                                                label: 'Ver finanzas',
                                            }}
                                        >
                                            <Table>
                                                <TableHeader>
                                                    <TableRow>
                                                        <TableHead>
                                                            Cliente
                                                        </TableHead>
                                                        <TableHead className="text-right">
                                                            Facturas
                                                        </TableHead>
                                                        <TableHead className="text-right">
                                                            Total
                                                        </TableHead>
                                                    </TableRow>
                                                </TableHeader>
                                                <TableBody>
                                                    {top_clients.map((c) => (
                                                        <TableRow
                                                            key={c.client_id}
                                                        >
                                                            <TableCell className="max-w-[22ch] truncate">
                                                                <Link
                                                                    href={`/clientes/${c.client_id}`}
                                                                    className="hover:underline"
                                                                >
                                                                    {c.name}
                                                                </Link>
                                                            </TableCell>
                                                            <TableCell className="text-right tabular-nums">
                                                                {
                                                                    c.invoices_count
                                                                }
                                                            </TableCell>
                                                            <TableCell className="text-right font-medium tabular-nums">
                                                                {fmtMoney(
                                                                    c.total,
                                                                    true,
                                                                )}
                                                            </TableCell>
                                                        </TableRow>
                                                    ))}
                                                </TableBody>
                                            </Table>
                                        </ListBlock>
                                    )}

                                    {pending_provisions &&
                                        pending_provisions.length > 0 && (
                                            <ListBlock
                                                title="Provisiones pendientes"
                                                meta={`${pending_provisions.length}`}
                                                link={{
                                                    href: '/finanzas',
                                                    label: 'Ver finanzas',
                                                }}
                                            >
                                                <Table>
                                                    <TableHeader>
                                                        <TableRow>
                                                            <TableHead>
                                                                Solicitada
                                                            </TableHead>
                                                            <TableHead className="text-right">
                                                                Pendiente
                                                            </TableHead>
                                                            <TableHead>
                                                                Expediente
                                                            </TableHead>
                                                        </TableRow>
                                                    </TableHeader>
                                                    <TableBody>
                                                        {pending_provisions.map(
                                                            (p) => {
                                                                const pending =
                                                                    Number.parseFloat(
                                                                        p.requested_amount,
                                                                    ) -
                                                                    Number.parseFloat(
                                                                        p.received_amount,
                                                                    );

                                                                return (
                                                                    <TableRow
                                                                        key={
                                                                            p.id
                                                                        }
                                                                    >
                                                                        <TableCell className="whitespace-nowrap">
                                                                            {fmtDate(
                                                                                p.requested_at,
                                                                            )}
                                                                        </TableCell>
                                                                        <TableCell className="text-right font-medium tabular-nums">
                                                                            {fmtMoney(
                                                                                String(
                                                                                    pending,
                                                                                ),
                                                                                true,
                                                                            )}
                                                                        </TableCell>
                                                                        <TableCell className="font-mono text-sm">
                                                                            {p.case ? (
                                                                                <Link
                                                                                    href={`/expedientes/${p.case.id}`}
                                                                                    className="hover:underline"
                                                                                >
                                                                                    {
                                                                                        p
                                                                                            .case
                                                                                            .number
                                                                                    }
                                                                                </Link>
                                                                            ) : (
                                                                                '—'
                                                                            )}
                                                                        </TableCell>
                                                                    </TableRow>
                                                                );
                                                            },
                                                        )}
                                                    </TableBody>
                                                </Table>
                                            </ListBlock>
                                        )}
                                </section>
                            </TabsContent>
                        )}

                        {/* ACTIVIDAD RECIENTE */}
                        <TabsContent
                            value="actividad"
                            className="mt-6 space-y-10"
                        >
                            <section className="grid gap-10 lg:grid-cols-2">
                                <ListBlock title="Documentos recientes">
                                    {recent_documents.length === 0 ? (
                                        <div className="space-y-2">
                                            <Skeleton className="h-9 w-full" />
                                            <Skeleton className="h-9 w-full" />
                                            <Skeleton className="h-9 w-full" />
                                            <p className="pt-2 text-xs text-muted-foreground">
                                                Aún no se han subido
                                                documentos.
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
                                                Aún no se han registrado
                                                comunicaciones.
                                            </p>
                                        </div>
                                    ) : (
                                        <ul className="divide-y divide-border/60">
                                            {recent_communications.map((c) => (
                                                <li
                                                    key={c.id}
                                                    className="flex items-center justify-between gap-3 py-2 text-sm"
                                                >
                                                    <span className="flex flex-col">
                                                        <span className="truncate">
                                                            {c.subject ??
                                                                '(sin asunto)'}
                                                        </span>
                                                        <span className="text-xs text-muted-foreground">
                                                            {fmtDateTime(
                                                                c.occurred_at,
                                                            )}
                                                        </span>
                                                    </span>
                                                    <span className="font-mono text-xs whitespace-nowrap text-muted-foreground">
                                                        {c.case?.number ?? ''}
                                                    </span>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </ListBlock>
                            </section>
                        </TabsContent>
                    </Tabs>
                </Reveal>
            </div>
        </AppLayout>
    );
}

/* ----- Primitivos editoriales ----- */

function StatInline({
    label,
    value,
    sub,
    big = false,
    tone,
}: {
    label: string;
    value: string | number;
    sub?: string;
    big?: boolean;
    tone?: 'attention' | 'warning' | 'danger';
}) {
    const toneClass =
        tone === 'danger'
            ? 'text-destructive'
            : tone === 'warning'
              ? 'text-warning'
              : tone === 'attention'
                ? 'text-primary'
                : '';

    return (
        <div className="flex flex-col gap-0.5">
            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {label}
            </dt>
            <dd
                className={`tabular-nums ${big ? 'text-xl font-semibold' : 'text-base font-medium'} ${toneClass}`}
            >
                {value}
            </dd>
            {sub && <p className="text-xs text-muted-foreground">{sub}</p>}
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

/* ----- Charts ----- */

function CasesByStatusChart({ data }: { data: RowByStatus[] }) {
    if (data.length === 0) {
        return (
            <p className="py-8 text-center text-sm text-muted-foreground">
                Sin datos.
            </p>
        );
    }

    const config = data.reduce<ChartConfig>((acc, row, i) => {
        acc[row.status] = {
            label: row.label,
            color: PIE_COLORS[i % PIE_COLORS.length],
        };

        return acc;
    }, {});

    return (
        <ChartContainer config={config} className="mx-auto h-[260px] w-full">
            <PieChart>
                <ChartTooltip
                    content={<ChartTooltipContent nameKey="label" />}
                />
                <Pie
                    data={data}
                    dataKey="count"
                    nameKey="label"
                    innerRadius={50}
                    outerRadius={90}
                    paddingAngle={2}
                    strokeWidth={2}
                >
                    {data.map((row, i) => (
                        <Cell
                            key={row.status}
                            fill={PIE_COLORS[i % PIE_COLORS.length]}
                        />
                    ))}
                </Pie>
                <ChartLegend
                    content={<ChartLegendContent nameKey="label" />}
                    verticalAlign="bottom"
                />
            </PieChart>
        </ChartContainer>
    );
}

function CasesByLegalAreaChart({ data }: { data: RowByLegalArea[] }) {
    if (data.length === 0) {
        return (
            <p className="py-8 text-center text-sm text-muted-foreground">
                Sin datos.
            </p>
        );
    }

    const config = data.reduce<ChartConfig>((acc, row, i) => {
        acc[row.legal_area] = {
            label: row.label,
            color: PIE_COLORS[i % PIE_COLORS.length],
        };

        return acc;
    }, {});

    return (
        <ChartContainer config={config} className="mx-auto h-[260px] w-full">
            <PieChart>
                <ChartTooltip
                    content={<ChartTooltipContent nameKey="label" />}
                />
                <Pie
                    data={data}
                    dataKey="count"
                    nameKey="label"
                    innerRadius={50}
                    outerRadius={90}
                    paddingAngle={2}
                    strokeWidth={2}
                >
                    {data.map((row, i) => (
                        <Cell
                            key={row.legal_area}
                            fill={PIE_COLORS[i % PIE_COLORS.length]}
                        />
                    ))}
                </Pie>
                <ChartLegend
                    content={<ChartLegendContent nameKey="label" />}
                    verticalAlign="bottom"
                />
            </PieChart>
        </ChartContainer>
    );
}

function CasesByResponsibleChart({ data }: { data: RowByResponsible[] }) {
    if (data.length === 0) {
        return (
            <p className="py-8 text-center text-sm text-muted-foreground">
                Sin datos.
            </p>
        );
    }

    const height = Math.max(180, data.length * 32);
    const config = {
        count: { label: 'Expedientes', color: 'var(--chart-1)' },
    } satisfies ChartConfig;

    return (
        <ChartContainer
            config={config}
            className="w-full"
            style={{ height: `${height}px` }}
        >
            <BarChart
                data={data}
                layout="vertical"
                margin={{ top: 4, right: 16, left: 8, bottom: 4 }}
            >
                <CartesianGrid horizontal={false} strokeDasharray="3 3" />
                <XAxis type="number" allowDecimals={false} />
                <YAxis
                    type="category"
                    dataKey="name"
                    width={140}
                    tickLine={false}
                    axisLine={false}
                />
                <ChartTooltip content={<ChartTooltipContent />} />
                <Bar dataKey="count" fill="var(--color-count)" radius={4} />
            </BarChart>
        </ChartContainer>
    );
}

function MonthlyCasesChart({ data }: { data: RowMonthlyCases[] }) {
    const config = {
        opened: { label: 'Aperturas', color: 'var(--chart-1)' },
        closed: { label: 'Cierres', color: 'var(--chart-2)' },
    } satisfies ChartConfig;

    return (
        <ChartContainer config={config} className="h-[260px] w-full">
            <LineChart
                data={data}
                margin={{ top: 8, right: 16, left: 0, bottom: 8 }}
            >
                <CartesianGrid strokeDasharray="3 3" vertical={false} />
                <XAxis
                    dataKey="label"
                    tickLine={false}
                    axisLine={false}
                    tickMargin={8}
                />
                <YAxis
                    tickLine={false}
                    axisLine={false}
                    width={32}
                    allowDecimals={false}
                />
                <ChartTooltip content={<ChartTooltipContent />} />
                <Legend />
                <Line
                    dataKey="opened"
                    type="monotone"
                    stroke="var(--color-opened)"
                    strokeWidth={2}
                    dot={{ r: 3 }}
                    activeDot={{ r: 5 }}
                />
                <Line
                    dataKey="closed"
                    type="monotone"
                    stroke="var(--color-closed)"
                    strokeWidth={2}
                    dot={{ r: 3 }}
                    activeDot={{ r: 5 }}
                />
            </LineChart>
        </ChartContainer>
    );
}

function MonthlyFinanceChart({ data }: { data: RowMonthlyFinance[] }) {
    const numericData = data.map((row) => ({
        ...row,
        invoiced: Number.parseFloat(row.invoiced),
        collected: Number.parseFloat(row.collected),
    }));
    const config = {
        invoiced: { label: 'Facturado', color: 'var(--chart-3)' },
        collected: { label: 'Cobrado', color: 'var(--chart-2)' },
    } satisfies ChartConfig;

    return (
        <ChartContainer config={config} className="h-[280px] w-full">
            <BarChart
                data={numericData}
                margin={{ top: 8, right: 16, left: 0, bottom: 8 }}
            >
                <CartesianGrid strokeDasharray="3 3" vertical={false} />
                <XAxis
                    dataKey="label"
                    tickLine={false}
                    axisLine={false}
                    tickMargin={8}
                />
                <YAxis
                    tickLine={false}
                    axisLine={false}
                    width={56}
                    tickFormatter={(v: number) =>
                        v >= 1000 ? `${Math.round(v / 1000)}k` : `${v}`
                    }
                />
                <ChartTooltip
                    content={
                        <ChartTooltipContent
                            formatter={(value) =>
                                fmtMoney(value as number, true)
                            }
                        />
                    }
                />
                <Legend />
                <Bar
                    dataKey="invoiced"
                    fill="var(--color-invoiced)"
                    radius={4}
                />
                <Bar
                    dataKey="collected"
                    fill="var(--color-collected)"
                    radius={4}
                />
            </BarChart>
        </ChartContainer>
    );
}

function TaskTable({
    tasks,
    highlightOverdue = false,
}: {
    tasks: RowTask[];
    highlightOverdue?: boolean;
}) {
    return (
        <Table>
            <TableHeader>
                <TableRow>
                    <TableHead>Vence</TableHead>
                    <TableHead>Tarea</TableHead>
                    <TableHead>Responsable</TableHead>
                    <TableHead>Expediente</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {tasks.map((t) => (
                    <TableRow key={t.id}>
                        <TableCell className="whitespace-nowrap">
                            {fmtDate(t.due_at)}
                            {highlightOverdue &&
                                t.days_overdue !== undefined && (
                                    <Badge
                                        variant="destructive"
                                        className="ml-2 text-xs"
                                    >
                                        {t.days_overdue}d
                                    </Badge>
                                )}
                        </TableCell>
                        <TableCell className="max-w-[22ch] truncate">
                            {t.title}
                        </TableCell>
                        <TableCell>{t.assignee?.name ?? '—'}</TableCell>
                        <TableCell className="font-mono text-sm">
                            {t.case ? (
                                <Link
                                    href={`/expedientes/${t.case.id}`}
                                    className="hover:underline"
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
    );
}
