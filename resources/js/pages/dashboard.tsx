import { Head, Link } from '@inertiajs/react';
import {
    AlertCircle,
    Banknote,
    BarChart3,
    CalendarClock,
    FileText,
    Gavel,
    LineChart as LineChartIcon,
    ListChecks,
    MessageSquare,
} from 'lucide-react';

import { CasesPerMonthChart } from '@/components/Dashboard/CasesPerMonthChart';
import { InvoicedVsCollectedChart } from '@/components/Dashboard/InvoicedVsCollectedChart';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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
    const hasCasesSeries = cases_per_month.some((m) => m.count > 0);
    const hasFinanceSeries =
        invoiced_vs_collected !== null &&
        invoiced_vs_collected.some(
            (m) => Number(m.invoiced) > 0 || Number(m.collected) > 0,
        );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-6 p-3 lg:p-6">
                <Heading
                    title="Panel del despacho"
                    description={
                        permissions.canViewAll
                            ? 'Estado global. Próximos eventos, tareas y avisos.'
                            : 'Resumen de tus expedientes y tareas.'
                    }
                />

                <div className="grid gap-4 md:grid-cols-3">
                    <Card>
                        <CardHeader className="flex flex-row items-start justify-between gap-2">
                            <div>
                                <CardDescription>
                                    Expedientes activos
                                </CardDescription>
                                <CardTitle className="text-2xl">
                                    {totalCases}
                                </CardTitle>
                            </div>
                            <Gavel
                                className="size-5 text-muted-foreground"
                                aria-hidden
                            />
                        </CardHeader>
                        <CardContent className="text-sm text-muted-foreground">
                            <ul className="space-y-1">
                                {cases_by_status.slice(0, 4).map((r) => (
                                    <li
                                        key={r.status}
                                        className="flex justify-between"
                                    >
                                        <span className="truncate">
                                            {r.label}
                                        </span>
                                        <span className="font-medium tabular-nums">
                                            {r.count}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-start justify-between gap-2">
                            <div>
                                <CardDescription>
                                    Próximos eventos
                                </CardDescription>
                                <CardTitle className="text-2xl">
                                    {upcoming_events.length}
                                </CardTitle>
                            </div>
                            <CalendarClock
                                className="size-5 text-muted-foreground"
                                aria-hidden
                            />
                        </CardHeader>
                        <CardContent className="text-sm text-muted-foreground">
                            14 días
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-start justify-between gap-2">
                            <div>
                                <CardDescription>
                                    Tareas pendientes
                                </CardDescription>
                                <CardTitle className="text-2xl">
                                    {pending_tasks.length}
                                </CardTitle>
                            </div>
                            <ListChecks
                                className="size-5 text-muted-foreground"
                                aria-hidden
                            />
                        </CardHeader>
                        <CardContent className="text-sm text-muted-foreground">
                            Asignadas o en mis casos
                        </CardContent>
                    </Card>
                </div>

                {/* Charts */}
                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <LineChartIcon className="size-4" aria-hidden />
                                Expedientes por mes
                            </CardTitle>
                            <CardDescription>
                                Aperturas en los últimos 6 meses.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {hasCasesSeries ? (
                                <CasesPerMonthChart data={cases_per_month} />
                            ) : (
                                <ChartEmpty label="Sin aperturas en este periodo." />
                            )}
                        </CardContent>
                    </Card>

                    {permissions.canViewFinance && invoiced_vs_collected && (
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <BarChart3 className="size-4" aria-hidden />
                                    Facturado vs cobrado
                                    <span className="ml-1 text-xs font-normal text-muted-foreground">
                                        (EUR)
                                    </span>
                                </CardTitle>
                                <CardDescription>
                                    Últimos 6 meses.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {hasFinanceSeries ? (
                                    <InvoicedVsCollectedChart
                                        data={invoiced_vs_collected}
                                    />
                                ) : (
                                    <ChartEmpty label="Sin actividad financiera en este periodo." />
                                )}
                            </CardContent>
                        </Card>
                    )}
                </div>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <CalendarClock className="size-4" aria-hidden />
                                Próximos eventos
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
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
                                                Sin eventos próximos.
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
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <ListChecks className="size-4" aria-hidden />
                                Tareas pendientes
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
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
                                                Sin tareas pendientes.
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
                        </CardContent>
                    </Card>

                    {permissions.canViewFinance && pending_provisions && (
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <Banknote className="size-4" aria-hidden />
                                    Provisiones pendientes
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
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
                                                    Sin provisiones pendientes.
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
                            </CardContent>
                        </Card>
                    )}

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <FileText className="size-4" aria-hidden />
                                Documentos recientes
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {recent_documents.length === 0 ? (
                                <div className="space-y-2">
                                    <Skeleton className="h-9 w-full" />
                                    <Skeleton className="h-9 w-full" />
                                    <Skeleton className="h-9 w-full" />
                                    <p className="pt-2 text-center text-xs text-muted-foreground">
                                        Sin documentos recientes.
                                    </p>
                                </div>
                            ) : (
                                <ul className="space-y-2 text-sm">
                                    {recent_documents.map((d) => (
                                        <li
                                            key={d.id}
                                            className="flex items-center justify-between gap-2 rounded border p-2"
                                        >
                                            <span className="truncate">
                                                {d.title}
                                            </span>
                                            <span className="font-mono text-xs whitespace-nowrap text-muted-foreground">
                                                {d.case?.number ?? ''}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <MessageSquare className="size-4" aria-hidden />
                                Comunicaciones recientes
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {recent_communications.length === 0 ? (
                                <div className="space-y-2">
                                    <Skeleton className="h-9 w-full" />
                                    <Skeleton className="h-9 w-full" />
                                    <Skeleton className="h-9 w-full" />
                                    <p className="pt-2 text-center text-xs text-muted-foreground">
                                        Sin comunicaciones recientes.
                                    </p>
                                </div>
                            ) : (
                                <ul className="space-y-2 text-sm">
                                    {recent_communications.map((c) => (
                                        <li
                                            key={c.id}
                                            className="flex items-center justify-between gap-2 rounded border p-2"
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
                        </CardContent>
                    </Card>
                </div>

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

function ChartEmpty({ label }: { label: string }) {
    return (
        <div className="flex h-[220px] items-center justify-center rounded-md border border-dashed text-xs text-muted-foreground">
            {label}
        </div>
    );
}
