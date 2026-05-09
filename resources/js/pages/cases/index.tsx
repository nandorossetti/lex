import { Head, Link, router } from '@inertiajs/react';
import { Eye, Gavel, Pencil, Plus, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { CasePriorityBadge } from '@/components/cases/CasePriorityBadge';
import { CaseStatusBadge } from '@/components/cases/CaseStatusBadge';
import { ConfidentialityBadge } from '@/components/cases/ConfidentialityBadge';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { PaginationLinks } from '@/components/pagination-links';
import { PermissionGate } from '@/components/permission-gate';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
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
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import type { CaseListRow, CaseOptions } from '@/types/cases';

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
    meta: {
        total: number;
        current_page: number;
        last_page: number;
        from: number | null;
        to: number | null;
        per_page: number;
    };
};

type Filters = {
    q: string;
    legal_area: string;
    status: string;
    responsible: number | null;
    archived: boolean;
};

type Props = {
    cases: Paginated<CaseListRow>;
    filters: Filters;
    options: CaseOptions;
    permissions: { canCreate: boolean; canViewAll: boolean };
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Expedientes', href: '/expedientes' },
];

const ALL = '__all__';

export default function CasesIndex({ cases, filters, options }: Props) {
    const [q, setQ] = useState(filters.q ?? '');
    const [legalArea, setLegalArea] = useState<string>(
        filters.legal_area ?? '',
    );
    const [status, setStatus] = useState<string>(filters.status ?? '');
    const [archived, setArchived] = useState<boolean>(
        Boolean(filters.archived),
    );

    const isMounted = useRef(false);

    useEffect(() => {
        if (!isMounted.current) {
            isMounted.current = true;

            return;
        }

        const handle = window.setTimeout(() => {
            router.get(
                '/expedientes',
                {
                    q: q || undefined,
                    legal_area: legalArea || undefined,
                    status: status || undefined,
                    archived: archived ? 1 : undefined,
                },
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                    only: ['cases', 'filters'],
                },
            );
        }, 400);

        return () => {
            window.clearTimeout(handle);
        };
    }, [q, legalArea, status, archived]);

    const isFiltered = Boolean(q || legalArea || status || archived);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Expedientes" />

            <div className="flex flex-col gap-6 p-3 lg:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title="Expedientes"
                        description="Asuntos abiertos en el despacho. Filtra por estado, materia o responsable."
                    />
                    <PermissionGate permission="cases.create">
                        <Button asChild>
                            <Link href="/expedientes/crear">
                                <Plus className="mr-2 h-4 w-4" />
                                Nuevo expediente
                            </Link>
                        </Button>
                    </PermissionGate>
                </div>

                {/* Filtros */}
                <div className="grid gap-3 md:grid-cols-[1fr_220px_220px_auto]">
                    <div className="relative">
                        <Search
                            className="absolute top-1/2 left-2 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden
                        />
                        <Input
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Buscar por número, asunto, cliente, juzgado…"
                            className="pl-8"
                            aria-label="Buscar expedientes"
                        />
                    </div>

                    <Select
                        value={legalArea === '' ? ALL : legalArea}
                        onValueChange={(v) => setLegalArea(v === ALL ? '' : v)}
                    >
                        <SelectTrigger
                            className="w-full"
                            aria-label="Filtrar por materia"
                        >
                            <SelectValue placeholder="Todas las materias" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>
                                Todas las materias
                            </SelectItem>
                            {options.legal_areas.map((opt) => (
                                <SelectItem key={opt.value} value={opt.value}>
                                    {opt.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={status === '' ? ALL : status}
                        onValueChange={(v) => setStatus(v === ALL ? '' : v)}
                    >
                        <SelectTrigger
                            className="w-full"
                            aria-label="Filtrar por estado"
                        >
                            <SelectValue placeholder="Todos los estados" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>
                                Todos los estados
                            </SelectItem>
                            {options.statuses.map((opt) => (
                                <SelectItem key={opt.value} value={opt.value}>
                                    {opt.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <div className="flex items-center gap-2 rounded-md border px-3">
                        <Checkbox
                            id="archived-toggle"
                            checked={archived}
                            onCheckedChange={(v) => setArchived(Boolean(v))}
                        />
                        <Label
                            htmlFor="archived-toggle"
                            className="text-sm font-normal"
                        >
                            Mostrar archivados
                        </Label>
                    </div>
                </div>

                <div className="rounded-md border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Nº</TableHead>
                                <TableHead>Cliente</TableHead>
                                <TableHead>Asunto</TableHead>
                                <TableHead>Materia</TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead>Prioridad</TableHead>
                                <TableHead>Responsable</TableHead>
                                <TableHead>Apertura</TableHead>
                                <TableHead className="text-right">
                                    Acciones
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {cases.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={9}
                                        className="py-12 text-center"
                                    >
                                        <EmptyCasesState
                                            isFiltered={isFiltered}
                                        />
                                    </TableCell>
                                </TableRow>
                            )}
                            {cases.data.map((row) => (
                                <TableRow key={row.id}>
                                    <TableCell className="font-mono text-sm">
                                        <Link
                                            href={`/expedientes/${row.id}`}
                                            className="hover:underline"
                                        >
                                            {row.number}
                                        </Link>
                                    </TableCell>
                                    <TableCell className="font-medium">
                                        {row.client?.display_name ?? (
                                            <span className="text-muted-foreground">
                                                —
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="max-w-[280px]">
                                        <div className="flex flex-col gap-1">
                                            <Link
                                                href={`/expedientes/${row.id}`}
                                                className="truncate hover:underline"
                                                title={row.title}
                                            >
                                                {row.title}
                                            </Link>
                                            <ConfidentialityBadge
                                                level={
                                                    row.confidentiality_level
                                                }
                                                showIcon={false}
                                                className="w-fit text-[0.7rem]"
                                            />
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        <span className="inline-flex items-center rounded-md border border-input px-2 py-0.5 text-xs font-medium">
                                            {findLabel(
                                                row.legal_area,
                                                options.legal_areas,
                                            )}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        <CaseStatusBadge status={row.status} />
                                    </TableCell>
                                    <TableCell>
                                        <CasePriorityBadge
                                            priority={row.priority}
                                        />
                                    </TableCell>
                                    <TableCell className="text-sm">
                                        {row.responsible?.name ?? (
                                            <span className="text-muted-foreground">
                                                Sin asignar
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-sm text-muted-foreground">
                                        {row.opened_at
                                            ? new Date(
                                                  row.opened_at,
                                              ).toLocaleDateString('es-ES')
                                            : '—'}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <div className="inline-flex items-center gap-1">
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                asChild
                                                aria-label={`Ver expediente ${row.number}`}
                                            >
                                                <Link
                                                    href={`/expedientes/${row.id}`}
                                                >
                                                    <Eye className="h-4 w-4" />
                                                </Link>
                                            </Button>
                                            <PermissionGate permission="cases.update">
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    asChild
                                                    aria-label={`Editar expediente ${row.number}`}
                                                >
                                                    <Link
                                                        href={`/expedientes/${row.id}/editar`}
                                                    >
                                                        <Pencil className="h-4 w-4" />
                                                    </Link>
                                                </Button>
                                            </PermissionGate>
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                {cases.meta.last_page > 1 && (
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="text-sm text-muted-foreground">
                            Mostrando {cases.meta.from ?? 0}–
                            {cases.meta.to ?? 0} de {cases.meta.total}
                        </p>
                        <PaginationLinks links={cases.links} />
                    </div>
                )}
            </div>
        </AppLayout>
    );
}

function findLabel(
    value: string,
    options: Array<{ value: string; label: string }>,
): string {
    return options.find((o) => o.value === value)?.label ?? value;
}

function EmptyCasesState({ isFiltered }: { isFiltered: boolean }) {
    if (isFiltered) {
        return (
            <EmptyState
                icon={<Search className="size-5" aria-hidden />}
                title="Ningún expediente coincide con los filtros"
                description="Prueba a cambiar la materia, el estado o el rango de fechas para ampliar la búsqueda."
            />
        );
    }

    return (
        <PermissionGate
            permission="cases.create"
            fallback={
                <EmptyState
                    icon={<Gavel className="size-5" aria-hidden />}
                    title="Sin expedientes asignados"
                    description="Cuando se te asigne un expediente, aparecerá aquí. Pide al administrador que te asigne uno o solicita permiso de creación."
                />
            }
        >
            <EmptyState
                icon={<Gavel className="size-5" aria-hidden />}
                title="Abre tu primer expediente"
                description="Cada expediente es el centro de trabajo: cliente, partes, procedimiento, documentos, agenda y economía. Empieza vinculando un cliente."
                action={{
                    label: 'Nuevo expediente',
                    href: '/expedientes/crear',
                }}
            />
        </PermissionGate>
    );
}
