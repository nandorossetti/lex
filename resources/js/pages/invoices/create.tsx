import { Head, router, useForm } from '@inertiajs/react';
import axios from 'axios';
import { ArrowLeft } from 'lucide-react';
import { useEffect, useState } from 'react';

import { ClientCombobox } from '@/components/cases/ClientCombobox';
import { InvoiceLinesEditor } from '@/components/finance/InvoiceLinesEditor';
import { MoneyAmount } from '@/components/finance/MoneyAmount';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import type { InvoiceLineDraft, InvoiceTotalsPreview } from '@/types/finance';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Finanzas', href: '/finanzas' },
    { title: 'Facturas', href: '/facturas' },
    { title: 'Nueva', href: '/facturas/crear' },
];

type FormData = {
    client_id: number | null;
    notes: string;
};

export default function InvoicesCreate() {
    const form = useForm<FormData>({
        client_id: null,
        notes: '',
    });

    const [clientLabel, setClientLabel] = useState<string | null>(null);

    const [lines, setLines] = useState<InvoiceLineDraft[]>([
        {
            description: '',
            quantity: '1',
            unit_price: '',
            tax_rate: '21',
            withholding_rate: '0',
        },
    ]);

    const [preview, setPreview] = useState<InvoiceTotalsPreview | null>(null);

    // Pre-cálculo de totales en el backend (sin persistir).
    useEffect(() => {
        const valid = lines.filter(
            (l) =>
                l.unit_price !== '' &&
                Number(l.quantity) > 0 &&
                Number(l.unit_price) >= 0,
        );

        const ctrl = new AbortController();
        let cancelled = false;

        const timer = setTimeout(() => {
            if (valid.length === 0) {
                if (!cancelled) {
                    setPreview(null);
                }

                return;
            }

            axios
                .post(
                    '/facturas/preview',
                    { lines: valid },
                    { signal: ctrl.signal },
                )
                .then((res) => {
                    if (!cancelled) {
                        setPreview(res.data as InvoiceTotalsPreview);
                    }
                })
                .catch(() => {
                    // Ignoramos errores de preview; la validación final
                    // ocurre al hacer submit.
                });
        }, 250);

        return () => {
            cancelled = true;
            ctrl.abort();
            clearTimeout(timer);
        };
    }, [lines]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        if (!form.data.client_id) {
            form.setError('client_id', 'Selecciona un cliente.');

            return;
        }

        if (lines.length === 0) {
            return;
        }

        form.transform(() => ({
            client_id: form.data.client_id,
            notes: form.data.notes,
            lines,
        }));
        form.post('/facturas', {
            preserveScroll: true,
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Nueva factura" />

            <div className="flex flex-col gap-4 p-3 lg:p-6">
                <div className="flex items-center justify-between gap-2">
                    <Heading
                        title="Nueva factura"
                        description="Las facturas se crean primero como borrador. Solo al emitir se asigna número y se quedan inmutables."
                    />
                    <Button
                        variant="outline"
                        onClick={() => router.visit('/facturas')}
                    >
                        <ArrowLeft className="mr-1 size-4" />
                        Volver
                    </Button>
                </div>

                <form onSubmit={submit} className="grid gap-4">
                    <Card>
                        <CardHeader>
                            <CardTitle>Cliente</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ClientCombobox
                                value={form.data.client_id}
                                valueLabel={clientLabel}
                                onChange={(id, label) => {
                                    form.setData('client_id', id);
                                    setClientLabel(label);
                                }}
                                required
                            />
                            <InputError
                                message={
                                    form.errors.client_id as string | undefined
                                }
                            />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Líneas</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <InvoiceLinesEditor
                                lines={lines}
                                onChange={setLines}
                                errors={form.errors as Record<string, string>}
                            />
                            <InputError
                                message={
                                    (form.errors as Record<string, string>)
                                        .lines
                                }
                            />
                        </CardContent>
                    </Card>

                    {preview && (
                        <Card>
                            <CardHeader>
                                <CardTitle>Totales</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-2 md:grid-cols-4">
                                <Field label="Base">
                                    <MoneyAmount value={preview.base} />
                                </Field>
                                <Field label="IVA">
                                    <MoneyAmount value={preview.vat} />
                                </Field>
                                <Field label="Retención">
                                    <MoneyAmount value={preview.withholding} />
                                </Field>
                                <Field label="Total" bold>
                                    <MoneyAmount value={preview.total} />
                                </Field>
                            </CardContent>
                        </Card>
                    )}

                    <Card>
                        <CardHeader>
                            <CardTitle>Notas</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Label htmlFor="invoice_notes">
                                Notas internas
                            </Label>
                            <Textarea
                                id="invoice_notes"
                                rows={3}
                                className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                                value={form.data.notes}
                                onChange={(e) =>
                                    form.setData('notes', e.target.value)
                                }
                                maxLength={5000}
                            />
                            <InputError message={form.errors.notes} />
                        </CardContent>
                    </Card>

                    <div className="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => router.visit('/facturas')}
                        >
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && (
                                <Spinner className="mr-1 size-4" />
                            )}
                            Crear borrador
                        </Button>
                    </div>
                </form>
            </div>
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
            <p className={`text-sm ${bold ? 'font-semibold' : ''}`}>
                {children}
            </p>
        </div>
    );
}
