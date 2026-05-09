import { Link } from '@inertiajs/react';

import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { EnumOption } from '@/types/clients';
import type {
    ExpenseResource,
    InvoiceSummary,
    PaymentResource,
    ProvisionResource,
} from '@/types/finance';

import { InvoiceStatusBadge } from './InvoiceStatusBadge';
import { MoneyAmount } from './MoneyAmount';

function findLabel(value: string | null, options: EnumOption[]): string {
    if (!value) {
        return '—';
    }

    return options.find((o) => o.value === value)?.label ?? value;
}

function formatDate(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    try {
        return new Date(value).toLocaleDateString('es-ES');
    } catch {
        return value;
    }
}

type Props = {
    provisions: ProvisionResource[];
    payments: PaymentResource[];
    expenses: ExpenseResource[];
    invoices: InvoiceSummary[];
    options: {
        provision_statuses: EnumOption[];
        payment_methods: EnumOption[];
        expense_types: EnumOption[];
        invoice_statuses: EnumOption[];
    };
};

export function CaseBalanceTable({
    provisions,
    payments,
    expenses,
    invoices,
    options,
}: Props) {
    return (
        <div className="space-y-6">
            <Section title={`Provisiones (${provisions.length})`}>
                {provisions.length === 0 ? (
                    <Empty />
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Concepto</TableHead>
                                <TableHead>Solicitada</TableHead>
                                <TableHead>Solicitada en</TableHead>
                                <TableHead>Recibida</TableHead>
                                <TableHead>Recibida en</TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead>Forma</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {provisions.map((p) => (
                                <TableRow key={p.id}>
                                    <TableCell className="max-w-[24rem] whitespace-normal">
                                        {p.concept}
                                    </TableCell>
                                    <TableCell>
                                        <MoneyAmount
                                            value={p.requested_amount}
                                        />
                                    </TableCell>
                                    <TableCell>
                                        {formatDate(p.requested_at)}
                                    </TableCell>
                                    <TableCell>
                                        <MoneyAmount
                                            value={p.received_amount}
                                        />
                                    </TableCell>
                                    <TableCell>
                                        {formatDate(p.received_at)}
                                    </TableCell>
                                    <TableCell>
                                        {findLabel(
                                            p.status,
                                            options.provision_statuses,
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        {findLabel(
                                            p.payment_method,
                                            options.payment_methods,
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </Section>

            <Section title={`Pagos (${payments.length})`}>
                {payments.length === 0 ? (
                    <Empty />
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Fecha</TableHead>
                                <TableHead>Importe</TableHead>
                                <TableHead>Concepto</TableHead>
                                <TableHead>Forma</TableHead>
                                <TableHead>Factura</TableHead>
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
                                    <TableCell className="max-w-[24rem] whitespace-normal">
                                        {p.concept ?? '—'}
                                    </TableCell>
                                    <TableCell>
                                        {findLabel(
                                            p.payment_method,
                                            options.payment_methods,
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        {p.invoice_id ? (
                                            <Link
                                                href={`/facturas/${p.invoice_id}`}
                                                className="text-primary underline-offset-4 hover:underline"
                                            >
                                                Ver factura
                                            </Link>
                                        ) : (
                                            '—'
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </Section>

            <Section title={`Gastos (${expenses.length})`}>
                {expenses.length === 0 ? (
                    <Empty />
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Fecha</TableHead>
                                <TableHead>Tipo</TableHead>
                                <TableHead>Concepto</TableHead>
                                <TableHead>Pagado a</TableHead>
                                <TableHead>Importe</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {expenses.map((e) => (
                                <TableRow key={e.id}>
                                    <TableCell>
                                        {formatDate(e.expense_date)}
                                    </TableCell>
                                    <TableCell>
                                        {findLabel(
                                            e.expense_type,
                                            options.expense_types,
                                        )}
                                    </TableCell>
                                    <TableCell className="max-w-[24rem] whitespace-normal">
                                        {e.concept}
                                    </TableCell>
                                    <TableCell>{e.paid_to ?? '—'}</TableCell>
                                    <TableCell>
                                        <MoneyAmount value={e.amount} />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </Section>

            <Section title={`Facturas (${invoices.length})`}>
                {invoices.length === 0 ? (
                    <Empty />
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Nº factura</TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead>Emitida</TableHead>
                                <TableHead>Total</TableHead>
                                <TableHead className="w-[1%]" />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {invoices.map((i) => (
                                <TableRow key={i.id}>
                                    <TableCell className="font-mono text-xs">
                                        {i.invoice_number ?? 'Sin emitir'}
                                    </TableCell>
                                    <TableCell>
                                        <InvoiceStatusBadge status={i.status} />
                                    </TableCell>
                                    <TableCell>
                                        {formatDate(i.issued_at)}
                                    </TableCell>
                                    <TableCell>
                                        <MoneyAmount value={i.total_amount} />
                                    </TableCell>
                                    <TableCell>
                                        <Link
                                            href={`/facturas/${i.id}`}
                                            className="text-primary underline-offset-4 hover:underline"
                                        >
                                            Ver
                                        </Link>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </Section>
        </div>
    );
}

function Section({
    title,
    children,
}: {
    title: string;
    children: React.ReactNode;
}) {
    return (
        <div>
            <h3 className="mb-2 text-sm font-semibold">{title}</h3>
            {children}
        </div>
    );
}

function Empty() {
    return (
        <p className="rounded-md border border-dashed py-6 text-center text-xs text-muted-foreground">
            Aún sin movimientos. Provisiones, pagos y gastos del expediente
            aparecerán aquí.
        </p>
    );
}
