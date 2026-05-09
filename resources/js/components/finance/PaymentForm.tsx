import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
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
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import type { EnumOption } from '@/types/clients';
import type { InvoiceSummary } from '@/types/finance';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    caseId: number;
    paymentMethods: EnumOption[];
    /** Facturas emitidas pendientes a las que vincular el pago. */
    pendingInvoices?: InvoiceSummary[];
};

type FormData = {
    amount: string;
    paid_at: string;
    payment_method: string;
    concept: string;
    payer_name: string;
    invoice_id: string;
    notes: string;
};

const NONE = '__none__';

export function PaymentForm({
    open,
    onOpenChange,
    caseId,
    paymentMethods,
    pendingInvoices = [],
}: Props) {
    const today = new Date().toISOString().slice(0, 10);

    const form = useForm<FormData>({
        amount: '',
        paid_at: today,
        payment_method: 'transferencia',
        concept: '',
        payer_name: '',
        invoice_id: '',
        notes: '',
    });

    useEffect(() => {
        if (!open) {
            form.reset();
            form.clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        const payload: Record<string, unknown> = {
            amount: form.data.amount,
            paid_at: form.data.paid_at,
            payment_method: form.data.payment_method,
        };

        if (form.data.concept !== '') {
            payload.concept = form.data.concept;
        }

        if (form.data.payer_name !== '') {
            payload.payer_name = form.data.payer_name;
        }

        if (form.data.invoice_id !== '') {
            payload.invoice_id = Number(form.data.invoice_id);
        }

        if (form.data.notes !== '') {
            payload.notes = form.data.notes;
        }

        form.transform(() => payload);
        form.post(`/expedientes/${caseId}/pagos`, {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent className="sm:max-w-md">
                <SheetHeader>
                    <SheetTitle>Registrar pago</SheetTitle>
                    <SheetDescription>
                        Registra un pago recibido del cliente. Si lo relacionas
                        con una factura emitida, el saldo se actualizará
                        automáticamente.
                    </SheetDescription>
                </SheetHeader>

                <form onSubmit={submit} className="grid gap-4 px-4">
                    <div className="grid gap-2 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="payment_amount">
                                Importe
                                <span className="ml-1 text-destructive">*</span>
                            </Label>
                            <Input
                                id="payment_amount"
                                type="number"
                                inputMode="decimal"
                                step="0.01"
                                min="0.01"
                                value={form.data.amount}
                                onChange={(e) =>
                                    form.setData('amount', e.target.value)
                                }
                                required
                            />
                            <InputError message={form.errors.amount} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="payment_paid_at">
                                Fecha
                                <span className="ml-1 text-destructive">*</span>
                            </Label>
                            <DatePicker
                                id="payment_paid_at"
                                value={form.data.paid_at}
                                onChange={(v) => form.setData('paid_at', v)}
                                placeholder="Selecciona fecha"
                                disableFuture
                            />
                            <InputError message={form.errors.paid_at} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="payment_method">
                            Forma de pago
                            <span className="ml-1 text-destructive">*</span>
                        </Label>
                        <Select
                            value={form.data.payment_method}
                            onValueChange={(v) =>
                                form.setData('payment_method', v)
                            }
                        >
                            <SelectTrigger id="payment_method">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {paymentMethods.map((m) => (
                                    <SelectItem key={m.value} value={m.value}>
                                        {m.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.payment_method} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="payment_invoice">
                            Factura asociada
                        </Label>
                        <Select
                            value={
                                form.data.invoice_id === ''
                                    ? NONE
                                    : form.data.invoice_id
                            }
                            onValueChange={(v) =>
                                form.setData('invoice_id', v === NONE ? '' : v)
                            }
                        >
                            <SelectTrigger id="payment_invoice">
                                <SelectValue placeholder="—" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={NONE}>—</SelectItem>
                                {pendingInvoices.map((inv) => (
                                    <SelectItem
                                        key={inv.id}
                                        value={String(inv.id)}
                                    >
                                        {inv.invoice_number ?? '—'} —{' '}
                                        {inv.total_amount}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.invoice_id} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="payment_concept">Concepto</Label>
                        <Input
                            id="payment_concept"
                            value={form.data.concept}
                            onChange={(e) =>
                                form.setData('concept', e.target.value)
                            }
                            maxLength={255}
                        />
                        <InputError message={form.errors.concept} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="payment_payer_name">Pagador</Label>
                        <Input
                            id="payment_payer_name"
                            value={form.data.payer_name}
                            onChange={(e) =>
                                form.setData('payer_name', e.target.value)
                            }
                            maxLength={255}
                        />
                        <InputError message={form.errors.payer_name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="payment_notes">Notas</Label>
                        <Textarea
                            id="payment_notes"
                            rows={3}
                            className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                            value={form.data.notes}
                            onChange={(e) =>
                                form.setData('notes', e.target.value)
                            }
                            maxLength={5000}
                        />
                        <InputError message={form.errors.notes} />
                    </div>

                    <SheetFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && (
                                <Spinner className="mr-1 size-4" />
                            )}
                            Registrar pago
                        </Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>
    );
}
