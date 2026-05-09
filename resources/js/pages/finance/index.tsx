import { Head, Link } from '@inertiajs/react';
import { FileText, Plus } from 'lucide-react';

import { InvoiceStatusBadge } from '@/components/finance/InvoiceStatusBadge';
import { MoneyAmount } from '@/components/finance/MoneyAmount';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { usePermissions } from '@/hooks/use-permissions';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import type { InvoiceStatus, ProvisionStatus } from '@/types/finance';

type Props = {
    metrics: {
        year: number;
        total_cobrado_ytd: string;
        total_facturado_ytd: string;
        total_pendiente: string;
    };
    latestInvoices: Array<{
        id: number;
        invoice_number: string | null;
        issued_at: string | null;
        total_amount: string;
        status: InvoiceStatus;
        client_name: string | null;
    }>;
    latestPayments: Array<{
        id: number;
        amount: string;
        paid_at: string | null;
        client_name: string | null;
        case_number: string | null;
    }>;
    pendingProvisions: Array<{
        id: number;
        requested_amount: string;
        received_amount: string;
        status: ProvisionStatus;
        case_number: string | null;
        client_name: string | null;
    }>;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Finanzas', href: '/finanzas' },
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

export default function FinanceIndex({
    metrics,
    latestInvoices,
    latestPayments,
    pendingProvisions,
}: Props) {
    const { can } = usePermissions();

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Finanzas" />

            <div className="flex flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <Heading
                        title="Finanzas"
                        description={`Resumen económico del despacho · año ${metrics.year}`}
                    />
                    <div className="flex gap-2">
                        <Button asChild variant="outline">
                            <Link href="/facturas">
                                <FileText className="mr-1 size-4" />
                                Facturas
                            </Link>
                        </Button>
                        {can('finance.update') && (
                            <Button asChild>
                                <Link href="/facturas/crear">
                                    <Plus className="mr-1 size-4" />
                                    Nueva factura
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <div className="grid gap-3 md:grid-cols-3">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm text-muted-foreground">
                                Cobrado en {metrics.year}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-2xl font-semibold text-emerald-700 dark:text-emerald-400">
                                <MoneyAmount
                                    value={metrics.total_cobrado_ytd}
                                />
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm text-muted-foreground">
                                Facturado en {metrics.year}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-2xl font-semibold">
                                <MoneyAmount
                                    value={metrics.total_facturado_ytd}
                                />
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm text-muted-foreground">
                                Pendiente de cobro
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-2xl font-semibold text-amber-700 dark:text-amber-400">
                                <MoneyAmount value={metrics.total_pendiente} />
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-3 md:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>Últimas facturas emitidas</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {latestInvoices.length === 0 ? (
                                <Empty />
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Nº</TableHead>
                                            <TableHead>Cliente</TableHead>
                                            <TableHead>Estado</TableHead>
                                            <TableHead className="text-right">
                                                Total
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {latestInvoices.map((i) => (
                                            <TableRow key={i.id}>
                                                <TableCell className="font-mono text-xs">
                                                    <Link
                                                        href={`/facturas/${i.id}`}
                                                        className="text-primary underline-offset-4 hover:underline"
                                                    >
                                                        {i.invoice_number ??
                                                            '—'}
                                                    </Link>
                                                </TableCell>
                                                <TableCell>
                                                    {i.client_name ?? '—'}
                                                </TableCell>
                                                <TableCell>
                                                    <InvoiceStatusBadge
                                                        status={i.status}
                                                    />
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <MoneyAmount
                                                        value={i.total_amount}
                                                    />
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Últimos pagos recibidos</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {latestPayments.length === 0 ? (
                                <Empty />
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Fecha</TableHead>
                                            <TableHead>Cliente</TableHead>
                                            <TableHead>Expediente</TableHead>
                                            <TableHead className="text-right">
                                                Importe
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {latestPayments.map((p) => (
                                            <TableRow key={p.id}>
                                                <TableCell>
                                                    {formatDate(p.paid_at)}
                                                </TableCell>
                                                <TableCell>
                                                    {p.client_name ?? '—'}
                                                </TableCell>
                                                <TableCell className="font-mono text-xs">
                                                    {p.case_number ?? '—'}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <MoneyAmount
                                                        value={p.amount}
                                                    />
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Provisiones pendientes</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {pendingProvisions.length === 0 ? (
                            <Empty />
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Cliente</TableHead>
                                        <TableHead>Expediente</TableHead>
                                        <TableHead>Solicitada</TableHead>
                                        <TableHead>Recibida</TableHead>
                                        <TableHead>Estado</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {pendingProvisions.map((p) => (
                                        <TableRow key={p.id}>
                                            <TableCell>
                                                {p.client_name ?? '—'}
                                            </TableCell>
                                            <TableCell className="font-mono text-xs">
                                                {p.case_number ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                <MoneyAmount
                                                    value={p.requested_amount}
                                                />
                                            </TableCell>
                                            <TableCell>
                                                <MoneyAmount
                                                    value={p.received_amount}
                                                />
                                            </TableCell>
                                            <TableCell>{p.status}</TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

function Empty() {
    return (
        <p className="rounded-md border border-dashed py-6 text-center text-xs text-muted-foreground">
            Sin registros recientes.
        </p>
    );
}
