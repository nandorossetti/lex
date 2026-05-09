import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, FileEdit, Printer, X } from 'lucide-react';

import { useState } from 'react';
import { InvoiceStatusBadge } from '@/components/finance/InvoiceStatusBadge';
import { MoneyAmount } from '@/components/finance/MoneyAmount';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import type { EnumOption } from '@/types/clients';
import type { InvoiceStatus } from '@/types/finance';

type InvoiceLine = {
    id: number;
    description: string;
    quantity: string;
    unit_price: string;
    tax_rate: string;
    withholding_rate: string;
    line_total: string;
};

type Props = {
    invoice: {
        id: number;
        invoice_number: string | null;
        status: InvoiceStatus;
        issued_at: string | null;
        base_amount: string;
        vat_amount: string;
        withholding_amount: string;
        total_amount: string;
        notes: string | null;
        client: { id: number; display_name: string | null } | null;
        case: {
            id: number;
            number: string;
            title: string | null;
        } | null;
    };
    lines: InvoiceLine[];
    payments: Array<{
        id: number;
        amount: string;
        paid_at: string | null;
        payment_method: string;
        concept: string | null;
    }>;
    permissions: {
        canEdit: boolean;
        canIssue: boolean;
        canCancel: boolean;
        canDelete: boolean;
    };
    options: { statuses: EnumOption[] };
};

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

export default function InvoicesShow({
    invoice,
    lines,
    payments,
    permissions,
}: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Finanzas', href: '/finanzas' },
        { title: 'Facturas', href: '/facturas' },
        {
            title: invoice.invoice_number ?? `Borrador #${invoice.id}`,
            href: `/facturas/${invoice.id}`,
        },
    ];

    const [cancelOpen, setCancelOpen] = useState(false);
    const cancelForm = useForm({ reason: '' });

    const submitCancel = (e: React.FormEvent) => {
        e.preventDefault();
        cancelForm.post(`/facturas/${invoice.id}/anular`, {
            preserveScroll: true,
            onSuccess: () => {
                setCancelOpen(false);
                cancelForm.reset();
            },
        });
    };

    const issue = () => {
        router.post(
            `/facturas/${invoice.id}/emitir`,
            {},
            { preserveScroll: true },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={invoice.invoice_number ?? 'Factura'} />

            <div className="flex flex-col gap-4 p-3 lg:p-6">
                <div className="flex items-start justify-between gap-2">
                    <Heading
                        title={
                            invoice.invoice_number
                                ? `Factura ${invoice.invoice_number}`
                                : 'Borrador de factura'
                        }
                        description={invoice.client?.display_name ?? '—'}
                    />
                    <div className="flex items-center gap-2">
                        <Button variant="outline" asChild>
                            <Link href="/facturas">
                                <ArrowLeft className="mr-1 size-4" />
                                Volver
                            </Link>
                        </Button>
                        {permissions.canEdit && (
                            <Button asChild variant="outline">
                                <Link href={`/facturas/${invoice.id}/editar`}>
                                    <FileEdit className="mr-1 size-4" />
                                    Editar
                                </Link>
                            </Button>
                        )}
                        {permissions.canIssue && (
                            <Button onClick={issue}>
                                <Printer className="mr-1 size-4" />
                                Emitir
                            </Button>
                        )}
                        {permissions.canCancel && (
                            <Button
                                variant="outline"
                                onClick={() => setCancelOpen(true)}
                            >
                                <X className="mr-1 size-4" />
                                Anular
                            </Button>
                        )}
                    </div>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Resumen</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-3 md:grid-cols-4">
                        <Field label="Estado">
                            <InvoiceStatusBadge status={invoice.status} />
                        </Field>
                        <Field label="Emitida">
                            {formatDate(invoice.issued_at)}
                        </Field>
                        <Field label="Cliente">
                            {invoice.client?.display_name ?? '—'}
                        </Field>
                        <Field label="Expediente">
                            {invoice.case ? (
                                <Link
                                    href={`/expedientes/${invoice.case.id}`}
                                    className="text-primary underline-offset-4 hover:underline"
                                >
                                    {invoice.case.number}
                                </Link>
                            ) : (
                                '—'
                            )}
                        </Field>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Líneas</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Concepto</TableHead>
                                    <TableHead>Cant.</TableHead>
                                    <TableHead>Precio</TableHead>
                                    <TableHead>IVA</TableHead>
                                    <TableHead>Retención</TableHead>
                                    <TableHead className="text-right">
                                        Subtotal
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {lines.map((line) => (
                                    <TableRow key={line.id}>
                                        <TableCell className="max-w-[24rem] whitespace-normal">
                                            {line.description}
                                        </TableCell>
                                        <TableCell>{line.quantity}</TableCell>
                                        <TableCell>
                                            <MoneyAmount
                                                value={line.unit_price}
                                            />
                                        </TableCell>
                                        <TableCell>{line.tax_rate}%</TableCell>
                                        <TableCell>
                                            {line.withholding_rate}%
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <MoneyAmount
                                                value={line.line_total}
                                            />
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Totales</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-3 md:grid-cols-4">
                        <Field label="Base">
                            <MoneyAmount value={invoice.base_amount} />
                        </Field>
                        <Field label="IVA">
                            <MoneyAmount value={invoice.vat_amount} />
                        </Field>
                        <Field label="Retención">
                            <MoneyAmount value={invoice.withholding_amount} />
                        </Field>
                        <Field label="Total" bold>
                            <MoneyAmount value={invoice.total_amount} />
                        </Field>
                    </CardContent>
                </Card>

                {payments.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>
                                Pagos asociados ({payments.length})
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Fecha</TableHead>
                                        <TableHead>Importe</TableHead>
                                        <TableHead>Forma</TableHead>
                                        <TableHead>Concepto</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {payments.map((p) => (
                                        <TableRow key={p.id}>
                                            <TableCell>
                                                {formatDate(p.paid_at)}
                                            </TableCell>
                                            <TableCell>
                                                <MoneyAmount value={p.amount} />
                                            </TableCell>
                                            <TableCell>
                                                {p.payment_method}
                                            </TableCell>
                                            <TableCell className="max-w-[24rem] whitespace-normal">
                                                {p.concept ?? '—'}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>
                )}

                {invoice.notes && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Notas</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-sm whitespace-pre-line">
                                {invoice.notes}
                            </p>
                        </CardContent>
                    </Card>
                )}
            </div>

            <Dialog open={cancelOpen} onOpenChange={setCancelOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Anular factura</DialogTitle>
                        <DialogDescription>
                            La factura quedará marcada como anulada y no podrá
                            recibir pagos. Esta acción se registra en la
                            auditoría.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitCancel} className="grid gap-3">
                        <Label htmlFor="cancel_reason">Motivo (opcional)</Label>
                        <Textarea
                            id="cancel_reason"
                            rows={3}
                            className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                            value={cancelForm.data.reason}
                            onChange={(e) =>
                                cancelForm.setData('reason', e.target.value)
                            }
                            maxLength={500}
                        />
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setCancelOpen(false)}
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                disabled={cancelForm.processing}
                            >
                                Anular factura
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

function Field({
    label,
    children,
    bold,
}: {
    label: string;
    children: React.ReactNode;
    bold?: boolean;
}) {
    return (
        <div>
            <p className="mb-0.5 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {label}
            </p>
            <div className={`text-sm ${bold ? 'font-semibold' : ''}`}>
                {children}
            </div>
        </div>
    );
}
