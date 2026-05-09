import { Head, router } from '@inertiajs/react';
import { CalendarRange, Filter, X } from 'lucide-react';
import { useState } from 'react';

import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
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
import type { ReportsPayload } from '@/types/reports';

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

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Informes" />
            <div className="flex flex-col gap-4 p-4 md:p-6">
                <Heading
                    title="Informes operativos"
                    description={
                        canViewAll
                            ? 'Métricas globales del despacho.'
                            : 'Métricas restringidas a tus expedientes.'
                    }
                />

                {/* Filtros agrupados */}
                <div className="flex flex-wrap items-end gap-2 rounded-md border bg-card p-3">
                    <Popover>
                        <PopoverTrigger asChild>
                            <Button variant="outline" size="sm">
                                <CalendarRange
                                    className="mr-1 size-4"
                                    aria-hidden
                                />
                                {filters.from && filters.to
                                    ? `${filters.from} → ${filters.to}`
                                    : 'Rango de fechas'}
                            </Button>
                        </PopoverTrigger>
                        <PopoverContent className="w-72">
                            <div className="grid gap-3">
                                <div className="grid gap-1">
                                    <Label htmlFor="filter-from">Desde</Label>
                                    <Input
                                        id="filter-from"
                                        type="date"
                                        value={from}
                                        onChange={(e) =>
                                            setFrom(e.target.value)
                                        }
                                    />
                                </div>
                                <div className="grid gap-1">
                                    <Label htmlFor="filter-to">Hasta</Label>
                                    <Input
                                        id="filter-to"
                                        type="date"
                                        value={to}
                                        onChange={(e) => setTo(e.target.value)}
                                    />
                                </div>
                                <Button size="sm" onClick={apply}>
                                    Aplicar fechas
                                </Button>
                            </div>
                        </PopoverContent>
                    </Popover>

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

                <Tabs defaultValue="cases" className="w-full">
                    <TabsList>
                        <TabsTrigger value="cases">Expedientes</TabsTrigger>
                        <TabsTrigger value="agenda">Agenda</TabsTrigger>
                        {canViewFinance && (
                            <TabsTrigger value="finance">Finanzas</TabsTrigger>
                        )}
                    </TabsList>

                    <TabsContent value="cases" className="space-y-4">
                        <Card>
                            <CardHeader>
                                <CardTitle>Expedientes por estado</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Estado</TableHead>
                                            <TableHead className="text-right">
                                                Total
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {reports.cases_by_status.map((r) => (
                                            <TableRow key={r.status}>
                                                <TableCell>{r.label}</TableCell>
                                                <TableCell className="text-right tabular-nums">
                                                    {r.count}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    Expedientes por materia jurídica
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Materia</TableHead>
                                            <TableHead className="text-right">
                                                Total
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {reports.cases_by_legal_area.map(
                                            (r) => (
                                                <TableRow key={r.legal_area}>
                                                    <TableCell>
                                                        {r.label}
                                                    </TableCell>
                                                    <TableCell className="text-right tabular-nums">
                                                        {r.count}
                                                    </TableCell>
                                                </TableRow>
                                            ),
                                        )}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    Expedientes por responsable
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Abogado</TableHead>
                                            <TableHead className="text-right">
                                                Total
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {reports.cases_by_responsible.map(
                                            (r) => (
                                                <TableRow
                                                    key={r.responsible_user_id}
                                                >
                                                    <TableCell>
                                                        {r.name}
                                                    </TableCell>
                                                    <TableCell className="text-right tabular-nums">
                                                        {r.count}
                                                    </TableCell>
                                                </TableRow>
                                            ),
                                        )}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </TabsContent>

                    <TabsContent value="agenda" className="space-y-4">
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    Próximos juicios (30 días)
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Cuándo</TableHead>
                                            <TableHead>Título</TableHead>
                                            <TableHead>Expediente</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {reports.upcoming_trials.map((e) => (
                                            <TableRow key={e.id}>
                                                <TableCell className="whitespace-nowrap">
                                                    {e.starts_at}
                                                </TableCell>
                                                <TableCell>{e.title}</TableCell>
                                                <TableCell className="font-mono text-xs">
                                                    {e.case?.number ?? '—'}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Plazos críticos (15 días)</CardTitle>
                            </CardHeader>
                            <CardContent>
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
                                        {reports.critical_deadlines.map((t) => (
                                            <TableRow key={t.id}>
                                                <TableCell className="whitespace-nowrap">
                                                    {t.due_at}
                                                </TableCell>
                                                <TableCell>{t.title}</TableCell>
                                                <TableCell>
                                                    {t.assignee?.name ?? '—'}
                                                </TableCell>
                                                <TableCell className="font-mono text-xs">
                                                    {t.case?.number ?? '—'}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </TabsContent>

                    {canViewFinance && reports.pending_provisions && (
                        <TabsContent value="finance" className="space-y-4">
                            <Card>
                                <CardHeader>
                                    <CardTitle>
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
                                                <TableHead>Concepto</TableHead>
                                                <TableHead className="text-right">
                                                    Solicitado
                                                </TableHead>
                                                <TableHead className="text-right">
                                                    Recibido
                                                </TableHead>
                                                <TableHead>
                                                    Expediente
                                                </TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {reports.pending_provisions.map(
                                                (p) => (
                                                    <TableRow key={p.id}>
                                                        <TableCell className="whitespace-nowrap">
                                                            {p.requested_at}
                                                        </TableCell>
                                                        <TableCell>
                                                            {p.concept}
                                                        </TableCell>
                                                        <TableCell className="text-right tabular-nums">
                                                            {p.requested_amount}{' '}
                                                            €
                                                        </TableCell>
                                                        <TableCell className="text-right tabular-nums">
                                                            {p.received_amount}{' '}
                                                            €
                                                        </TableCell>
                                                        <TableCell className="font-mono text-xs">
                                                            {p.case?.number}
                                                        </TableCell>
                                                    </TableRow>
                                                ),
                                            )}
                                        </TableBody>
                                    </Table>
                                </CardContent>
                            </Card>

                            {reports.payments_in_range && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle>
                                            Pagos cobrados en el rango
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent className="grid grid-cols-3 gap-4 text-sm">
                                        <div>
                                            <p className="text-muted-foreground">
                                                Pagos
                                            </p>
                                            <p className="text-lg font-semibold tabular-nums">
                                                {
                                                    reports.payments_in_range
                                                        .count
                                                }
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-muted-foreground">
                                                Importe
                                            </p>
                                            <p className="text-lg font-semibold tabular-nums">
                                                {
                                                    reports.payments_in_range
                                                        .total_amount
                                                }{' '}
                                                €
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-muted-foreground">
                                                Rango
                                            </p>
                                            <p className="text-sm">
                                                {reports.payments_in_range.from}{' '}
                                                → {reports.payments_in_range.to}
                                            </p>
                                        </div>
                                    </CardContent>
                                </Card>
                            )}
                        </TabsContent>
                    )}
                </Tabs>
            </div>
        </AppLayout>
    );
}
