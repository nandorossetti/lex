import { Head, Link, router } from '@inertiajs/react';
import { Filter, X } from 'lucide-react';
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

import Heading from '@/components/heading';
import { Reveal } from '@/components/reveal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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
import type { BreadcrumbItem } from '@/types';
import type {
    ReportMonthlyCases,
    ReportMonthlyFinance,
    ReportRowByLegalArea,
    ReportRowByResponsible,
    ReportRowByStatus,
    ReportsPayload,
} from '@/types/reports';

type Props = {
    filters: {
        from: string;
        to: string;
        legal_area: string;
        responsible: number | null;
    };
    options: {
        legal_areas: { value: string; label: string }[];
        statuses: { value: string; label: string }[];
    };
    canViewAll: boolean;
    canViewFinance: boolean;
    reports: ReportsPayload;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Informes', href: '/informes' },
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

    if (Number.isNaN(n)) {
        return '—';
    }

    return (full ? eurFmtFull : eurFmt).format(n);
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

export default function ReportsIndex({
    filters,
    options,
    canViewAll,
    canViewFinance,
    reports,
}: Props) {
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [legalArea, setLegalArea] = useState(filters.legal_area);

    const apply = () => {
        router.get(
            '/informes',
            {
                from: from || undefined,
                to: to || undefined,
                legal_area: legalArea || undefined,
                responsible: filters.responsible || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const reset = () => {
        setFrom('');
        setTo('');
        setLegalArea('');
        router.get(
            '/informes',
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const hasActiveFilters =
        Boolean(filters.legal_area) ||
        Boolean(filters.responsible) ||
        Boolean(filters.from) ||
        Boolean(filters.to);

    const netFlow =
        canViewFinance && reports.kpis.invoiced_open_total !== undefined
            ? Number.parseFloat(reports.kpis.collected_in_range ?? '0') -
              Number.parseFloat(reports.kpis.invoiced_open_total ?? '0')
            : null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Informes" />
            <div className="flex flex-col gap-6 p-3 lg:p-6">
                <Heading
                    title="Panel ejecutivo"
                    description={
                        canViewAll
                            ? 'Visión global del despacho: actividad, agenda, finanzas y alertas.'
                            : 'Métricas restringidas a tus expedientes.'
                    }
                />

                {/* Filtros */}
                <div className="flex flex-wrap items-end gap-2 rounded-md border bg-card p-3">
                    <DateRangePicker
                        value={{ from, to }}
                        onChange={({ from: f, to: t }) => {
                            setFrom(f);
                            setTo(t);
                            router.get(
                                '/informes',
                                {
                                    from: f || undefined,
                                    to: t || undefined,
                                    legal_area: legalArea || undefined,
                                    responsible:
                                        filters.responsible || undefined,
                                },
                                {
                                    preserveState: true,
                                    preserveScroll: true,
                                    replace: true,
                                },
                            );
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
                                router.get(
                                    '/informes',
                                    {
                                        from: from || undefined,
                                        to: to || undefined,
                                        legal_area: next || undefined,
                                        responsible:
                                            filters.responsible || undefined,
                                    },
                                    {
                                        preserveState: true,
                                        preserveScroll: true,
                                        replace: true,
                                    },
                                );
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
                        onClick={apply}
                        aria-label="Aplicar filtros"
                    >
                        <Filter className="mr-1 size-4" />
                        Aplicar
                    </Button>

                    {hasActiveFilters && (
                        <Button size="sm" variant="ghost" onClick={reset}>
                            <X className="mr-1 size-4" />
                            Limpiar
                        </Button>
                    )}
                </div>

                {/* Resumen ejecutivo — jerarquía clara: 1 KPI heroico + strip */}
                <Reveal
                    as="section"
                    delay={60}
                    className="grid gap-8 border-y border-border/60 py-8 lg:grid-cols-[auto_1fr] lg:items-end"
                >
                    <div>
                        <p className="text-xs font-medium tracking-[0.18em] text-muted-foreground uppercase">
                            Expedientes activos
                        </p>
                        <p className="mt-1 text-5xl leading-none font-semibold tracking-tight tabular-nums">
                            {reports.kpis.active_cases}
                        </p>
                    </div>

                    <dl className="grid grid-cols-2 gap-x-8 gap-y-4 text-sm md:grid-cols-3 lg:grid-cols-5 lg:justify-end">
                        <StatInline
                            label="Aperturas en rango"
                            value={reports.kpis.opened_in_range}
                        />
                        <StatInline
                            label="Cierres en rango"
                            value={reports.kpis.closed_in_range}
                        />
                        <StatInline
                            label="Próximas vistas · 30d"
                            value={reports.kpis.upcoming_trials}
                            tone={
                                reports.kpis.upcoming_trials > 0
                                    ? 'attention'
                                    : undefined
                            }
                        />
                        <StatInline
                            label="Plazos · 7d"
                            value={reports.kpis.critical_deadlines_7d}
                            tone={
                                reports.kpis.critical_deadlines_7d > 0
                                    ? 'warning'
                                    : undefined
                            }
                        />
                        <StatInline
                            label="Tareas vencidas"
                            value={reports.kpis.overdue_tasks}
                            tone={
                                reports.kpis.overdue_tasks > 0
                                    ? 'danger'
                                    : undefined
                            }
                        />
                    </dl>
                </Reveal>

                {/* Strip financiero (solo si canViewFinance) — sin cards */}
                {canViewFinance && (
                    <Reveal
                        as="dl"
                        delay={120}
                        className="grid grid-cols-2 gap-x-8 gap-y-4 border-b border-border/60 pb-8 text-sm md:grid-cols-4"
                    >
                        <StatInline
                            label="Cartera pendiente"
                            value={fmtMoney(reports.kpis.invoiced_open_total)}
                            sub="Facturas emitidas no anuladas"
                            big
                        />
                        <StatInline
                            label="Cobrado en rango"
                            value={fmtMoney(reports.kpis.collected_in_range)}
                            sub={`${reports.kpis.collected_count_in_range ?? 0} pagos`}
                            big
                        />
                        <StatInline
                            label="Provisiones pendientes"
                            value={fmtMoney(
                                reports.kpis.provisions_pending_total,
                            )}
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

                <Reveal as="div" delay={180}>
                    <Tabs defaultValue="operativo" className="w-full">
                        <TabsList>
                            <TabsTrigger value="operativo">
                                Operación
                            </TabsTrigger>
                            <TabsTrigger value="agenda">
                                Agenda y plazos
                            </TabsTrigger>
                            {canViewFinance && (
                                <TabsTrigger value="finanzas">
                                    Finanzas
                                </TabsTrigger>
                            )}
                        </TabsList>

                        {/* OPERACIÓN */}
                        <TabsContent value="operativo" className="space-y-4">
                            <div className="grid gap-4 lg:grid-cols-2">
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="text-base">
                                            Distribución por estado
                                        </CardTitle>
                                        <CardDescription>
                                            Expedientes activos agrupados por
                                            estado actual.
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent>
                                        <CasesByStatusChart
                                            data={reports.cases_by_status}
                                        />
                                    </CardContent>
                                </Card>
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="text-base">
                                            Distribución por materia
                                        </CardTitle>
                                        <CardDescription>
                                            Carga de trabajo por área jurídica.
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent>
                                        <CasesByLegalAreaChart
                                            data={reports.cases_by_legal_area}
                                        />
                                    </CardContent>
                                </Card>
                            </div>

                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Aperturas y cierres por mes
                                    </CardTitle>
                                    <CardDescription>
                                        Últimos 12 meses. Indicador del flujo
                                        operativo del despacho.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <MonthlyCasesChart
                                        data={reports.monthly_cases}
                                    />
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Carga por responsable
                                    </CardTitle>
                                    <CardDescription>
                                        Top 20 abogados por número de
                                        expedientes activos.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <CasesByResponsibleChart
                                        data={reports.cases_by_responsible}
                                    />
                                </CardContent>
                            </Card>

                            {reports.stale_cases.length > 0 && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="text-base">
                                            Expedientes sin movimiento
                                        </CardTitle>
                                        <CardDescription>
                                            Más de 60 días sin cambios. Revisa
                                            prioridad o cierre.
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent>
                                        <Table>
                                            <TableHeader>
                                                <TableRow>
                                                    <TableHead>Nº</TableHead>
                                                    <TableHead>
                                                        Asunto
                                                    </TableHead>
                                                    <TableHead>
                                                        Estado
                                                    </TableHead>
                                                    <TableHead className="text-right">
                                                        Días sin actividad
                                                    </TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {reports.stale_cases.map(
                                                    (c) => (
                                                        <TableRow key={c.id}>
                                                            <TableCell className="font-mono text-xs">
                                                                <Link
                                                                    href={`/expedientes/${c.id}`}
                                                                    className="hover:underline"
                                                                >
                                                                    {c.number}
                                                                </Link>
                                                            </TableCell>
                                                            <TableCell className="max-w-[280px] truncate">
                                                                {c.title}
                                                            </TableCell>
                                                            <TableCell>
                                                                <Badge variant="outline">
                                                                    {
                                                                        c.status_label
                                                                    }
                                                                </Badge>
                                                            </TableCell>
                                                            <TableCell className="text-right tabular-nums">
                                                                {
                                                                    c.days_since_update
                                                                }{' '}
                                                                días
                                                            </TableCell>
                                                        </TableRow>
                                                    ),
                                                )}
                                            </TableBody>
                                        </Table>
                                    </CardContent>
                                </Card>
                            )}
                        </TabsContent>

                        {/* AGENDA Y PLAZOS */}
                        <TabsContent value="agenda" className="space-y-4">
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Próximos juicios (30 días)
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    {reports.upcoming_trials.length === 0 ? (
                                        <p className="text-sm text-muted-foreground">
                                            Sin juicios programados en los
                                            próximos 30 días.
                                        </p>
                                    ) : (
                                        <Table>
                                            <TableHeader>
                                                <TableRow>
                                                    <TableHead>
                                                        Cuándo
                                                    </TableHead>
                                                    <TableHead>
                                                        Título
                                                    </TableHead>
                                                    <TableHead>
                                                        Expediente
                                                    </TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {reports.upcoming_trials.map(
                                                    (e) => (
                                                        <TableRow key={e.id}>
                                                            <TableCell className="whitespace-nowrap">
                                                                {fmtDate(
                                                                    e.starts_at,
                                                                )}
                                                            </TableCell>
                                                            <TableCell className="max-w-[280px] truncate">
                                                                {e.title}
                                                            </TableCell>
                                                            <TableCell className="font-mono text-xs">
                                                                {e.case ? (
                                                                    <Link
                                                                        href={`/expedientes/${e.case.id}`}
                                                                        className="hover:underline"
                                                                    >
                                                                        {
                                                                            e
                                                                                .case
                                                                                .number
                                                                        }
                                                                    </Link>
                                                                ) : (
                                                                    '—'
                                                                )}
                                                            </TableCell>
                                                        </TableRow>
                                                    ),
                                                )}
                                            </TableBody>
                                        </Table>
                                    )}
                                </CardContent>
                            </Card>

                            <div className="grid gap-4 lg:grid-cols-2">
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="text-base">
                                            Plazos críticos (15 días)
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        {reports.critical_deadlines.length ===
                                        0 ? (
                                            <p className="text-sm text-muted-foreground">
                                                Sin plazos críticos.
                                            </p>
                                        ) : (
                                            <TaskTable
                                                tasks={
                                                    reports.critical_deadlines
                                                }
                                            />
                                        )}
                                    </CardContent>
                                </Card>
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="text-base">
                                            Tareas vencidas
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        {reports.overdue_tasks.length === 0 ? (
                                            <p className="text-sm text-muted-foreground">
                                                Sin tareas vencidas. Buen
                                                trabajo manteniendo los plazos
                                                al día.
                                            </p>
                                        ) : (
                                            <TaskTable
                                                tasks={reports.overdue_tasks}
                                                highlightOverdue
                                            />
                                        )}
                                    </CardContent>
                                </Card>
                            </div>
                        </TabsContent>

                        {/* FINANZAS */}
                        {canViewFinance && (
                            <TabsContent value="finanzas" className="space-y-4">
                                {reports.monthly_finance && (
                                    <Card>
                                        <CardHeader>
                                            <CardTitle className="text-base">
                                                Facturado vs cobrado por mes
                                            </CardTitle>
                                            <CardDescription>
                                                Últimos 12 meses (importes en
                                                euros).
                                            </CardDescription>
                                        </CardHeader>
                                        <CardContent>
                                            <MonthlyFinanceChart
                                                data={reports.monthly_finance}
                                            />
                                        </CardContent>
                                    </Card>
                                )}

                                <div className="grid gap-4 lg:grid-cols-2">
                                    {reports.top_clients &&
                                        reports.top_clients.length > 0 && (
                                            <Card>
                                                <CardHeader>
                                                    <CardTitle className="text-base">
                                                        Top 10 clientes
                                                        facturados
                                                    </CardTitle>
                                                    <CardDescription>
                                                        En el rango
                                                        seleccionado.
                                                    </CardDescription>
                                                </CardHeader>
                                                <CardContent>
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
                                                            {reports.top_clients.map(
                                                                (c) => (
                                                                    <TableRow
                                                                        key={
                                                                            c.client_id
                                                                        }
                                                                    >
                                                                        <TableCell className="max-w-[240px] truncate">
                                                                            <Link
                                                                                href={`/clientes/${c.client_id}`}
                                                                                className="hover:underline"
                                                                            >
                                                                                {
                                                                                    c.name
                                                                                }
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
                                                                ),
                                                            )}
                                                        </TableBody>
                                                    </Table>
                                                </CardContent>
                                            </Card>
                                        )}

                                    {reports.pending_provisions &&
                                        reports.pending_provisions.length >
                                            0 && (
                                            <Card>
                                                <CardHeader>
                                                    <CardTitle className="text-base">
                                                        Provisiones pendientes
                                                    </CardTitle>
                                                </CardHeader>
                                                <CardContent>
                                                    <Table>
                                                        <TableHeader>
                                                            <TableRow>
                                                                <TableHead>
                                                                    Solicitada
                                                                </TableHead>
                                                                <TableHead>
                                                                    Concepto
                                                                </TableHead>
                                                                <TableHead className="text-right">
                                                                    Solicitado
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
                                                            {reports.pending_provisions.map(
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
                                                                            <TableCell className="max-w-[180px] truncate">
                                                                                {
                                                                                    p.concept
                                                                                }
                                                                            </TableCell>
                                                                            <TableCell className="text-right tabular-nums">
                                                                                {fmtMoney(
                                                                                    p.requested_amount,
                                                                                    true,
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
                                                                            <TableCell className="font-mono text-xs">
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
                                                </CardContent>
                                            </Card>
                                        )}
                                </div>
                            </TabsContent>
                        )}
                    </Tabs>
                </Reveal>
            </div>
        </AppLayout>
    );
}

/* ----- StatInline (sin Card chrome — distill) ----- */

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

/* ----- Charts ----- */

function CasesByStatusChart({ data }: { data: ReportRowByStatus[] }) {
    if (data.length === 0) {
        return (
            <p className="py-8 text-center text-sm text-muted-foreground">
                Sin datos para el rango seleccionado.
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

function CasesByLegalAreaChart({ data }: { data: ReportRowByLegalArea[] }) {
    if (data.length === 0) {
        return (
            <p className="py-8 text-center text-sm text-muted-foreground">
                Sin datos para el rango seleccionado.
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

function CasesByResponsibleChart({ data }: { data: ReportRowByResponsible[] }) {
    if (data.length === 0) {
        return (
            <p className="py-8 text-center text-sm text-muted-foreground">
                Sin datos para el rango seleccionado.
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

function MonthlyCasesChart({ data }: { data: ReportMonthlyCases[] }) {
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

function MonthlyFinanceChart({ data }: { data: ReportMonthlyFinance[] }) {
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

/* ----- TaskTable reutilizable ----- */

function TaskTable({
    tasks,
    highlightOverdue = false,
}: {
    tasks: ReportsPayload['critical_deadlines'];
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
                        <TableCell className="max-w-[220px] truncate">
                            {t.title}
                        </TableCell>
                        <TableCell>{t.assignee?.name ?? '—'}</TableCell>
                        <TableCell className="font-mono text-xs">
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
