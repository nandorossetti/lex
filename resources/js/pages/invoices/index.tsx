import { Head, Link, router } from '@inertiajs/react';
import { Plus, Receipt } from 'lucide-react';
import { useEffect, useState } from 'react';

import { EmptyState } from '@/components/empty-state';
import { InvoiceStatusBadge } from '@/components/finance/InvoiceStatusBadge';
import { MoneyAmount } from '@/components/finance/MoneyAmount';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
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
import type { EnumOption } from '@/types/clients';
import type { InvoiceStatus } from '@/types/finance';

type Row = {
    id: number;
    invoice_number: string | null;
    status: InvoiceStatus;
    issued_at: string | null;
    total_amount: string;
    client: { id: number; display_name: string | null } | null;
    case: { id: number; number: string } | null;
};

type Props = {
    invoices: {
        data: Row[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    filters: { q: string; status: string };
    options: { statuses: EnumOption[] };
    permissions: { canCreate: boolean };
};

const ALL = '__all__';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Finanzas', href: '/finanzas' },
    { title: 'Facturas', href: '/facturas' },
];

function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    try {
        return new Date(value).toLocaleDateString('es-ES');
    } catch {
        return value;
    }
}

export default function InvoicesIndex({
    invoices,
    filters,
    options,
    permissions,
}: Props) {
    const [q, setQ] = useState(filters.q);
    const [status, setStatus] = useState(filters.status);

    useEffect(() => {
        const timer = setTimeout(() => {
            router.get(
                '/facturas',
                {
                    q: q || undefined,
                    status: status || undefined,
                },
                { preserveState: true, preserveScroll: true, replace: true },
            );
        }, 250);

        return () => clearTimeout(timer);
    }, [q, status]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Facturas" />

            <div className="flex flex-col gap-4 p-3 lg:p-6">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <Heading
                        title="Facturas"
                        description="Listado global de facturas del despacho."
                    />
                    {permissions.canCreate && (
                        <Button asChild>
                            <Link href="/facturas/crear">
                                <Plus className="mr-1 size-4" />
                                Nueva factura
                            </Link>
                        </Button>
                    )}
                </div>

                <div className="flex flex-wrap items-end gap-2">
                    <div className="grid gap-1">
                        <span className="text-xs text-muted-foreground">
                            Buscar
                        </span>
                        <Input
                            placeholder="Nº factura, cliente"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            className="w-64"
                        />
                    </div>
                    <div className="grid gap-1">
                        <span className="text-xs text-muted-foreground">
                            Estado
                        </span>
                        <Select
                            value={status === '' ? ALL : status}
                            onValueChange={(v) => setStatus(v === ALL ? '' : v)}
                        >
                            <SelectTrigger className="w-48">
                                <SelectValue placeholder="Todos" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>Todos</SelectItem>
                                {options.statuses.map((s) => (
                                    <SelectItem key={s.value} value={s.value}>
                                        {s.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                {invoices.data.length === 0 ? (
                    <div className="rounded-md border border-dashed">
                        <EmptyState
                            icon={<Receipt className="size-5" aria-hidden />}
                            title="Sin facturas todavía"
                            description="Las facturas que emitas a clientes aparecerán aquí. Empieza creando una desde un expediente con provisiones o pagos asociados."
                            action={
                                permissions.canCreate
                                    ? {
                                          label: 'Nueva factura',
                                          href: '/facturas/crear',
                                      }
                                    : undefined
                            }
                        />
                    </div>
                ) : (
                    <div className="rounded-md border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Nº factura</TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead>Emitida</TableHead>
                                    <TableHead>Cliente</TableHead>
                                    <TableHead>Expediente</TableHead>
                                    <TableHead className="text-right">
                                        Total
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {invoices.data.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell className="font-mono">
                                            <Link
                                                href={`/facturas/${row.id}`}
                                                className="text-primary underline-offset-4 hover:underline"
                                            >
                                                {row.invoice_number ??
                                                    'Borrador'}
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            <InvoiceStatusBadge
                                                status={row.status}
                                            />
                                        </TableCell>
                                        <TableCell>
                                            {formatDate(row.issued_at)}
                                        </TableCell>
                                        <TableCell>
                                            {row.client?.display_name ?? '—'}
                                        </TableCell>
                                        <TableCell className="font-mono text-xs">
                                            {row.case ? (
                                                <Link
                                                    href={`/expedientes/${row.case.id}`}
                                                    className="text-primary underline-offset-4 hover:underline"
                                                >
                                                    {row.case.number}
                                                </Link>
                                            ) : (
                                                '—'
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right font-medium">
                                            <MoneyAmount
                                                value={row.total_amount}
                                            />
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
