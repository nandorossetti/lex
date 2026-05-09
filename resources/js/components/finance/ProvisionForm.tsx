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

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    caseId: number;
    paymentMethods: EnumOption[];
};

type FormData = {
    requested_amount: string;
    received_amount: string;
    requested_at: string;
    received_at: string;
    concept: string;
    payment_method: string;
    notes: string;
};

const NONE = '__none__';

export function ProvisionForm({
    open,
    onOpenChange,
    caseId,
    paymentMethods,
}: Props) {
    const today = new Date().toISOString().slice(0, 10);

    const form = useForm<FormData>({
        requested_amount: '',
        received_amount: '',
        requested_at: today,
        received_at: '',
        concept: '',
        payment_method: '',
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
            requested_amount: form.data.requested_amount,
            requested_at: form.data.requested_at,
            concept: form.data.concept,
        };

        if (form.data.received_amount !== '') {
            payload.received_amount = form.data.received_amount;
        }

        if (form.data.received_at !== '') {
            payload.received_at = form.data.received_at;
        }

        if (form.data.payment_method !== '') {
            payload.payment_method = form.data.payment_method;
        }

        if (form.data.notes !== '') {
            payload.notes = form.data.notes;
        }

        form.transform(() => payload);
        form.post(`/expedientes/${caseId}/provisiones`, {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent className="sm:max-w-md">
                <SheetHeader>
                    <SheetTitle>Nueva provisión</SheetTitle>
                    <SheetDescription>
                        Registra una provisión de fondos asociada al expediente.
                    </SheetDescription>
                </SheetHeader>

                <form onSubmit={submit} className="grid gap-4 px-4">
                    <div className="grid gap-2">
                        <Label htmlFor="provision_concept">
                            Concepto
                            <span className="ml-1 text-destructive">*</span>
                        </Label>
                        <Input
                            id="provision_concept"
                            value={form.data.concept}
                            onChange={(e) =>
                                form.setData('concept', e.target.value)
                            }
                            required
                            maxLength={255}
                        />
                        <InputError message={form.errors.concept} />
                    </div>

                    <div className="grid gap-2 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="provision_requested_amount">
                                Importe solicitado
                                <span className="ml-1 text-destructive">*</span>
                            </Label>
                            <Input
                                id="provision_requested_amount"
                                type="number"
                                inputMode="decimal"
                                step="0.01"
                                min="0"
                                value={form.data.requested_amount}
                                onChange={(e) =>
                                    form.setData(
                                        'requested_amount',
                                        e.target.value,
                                    )
                                }
                                required
                            />
                            <InputError
                                message={form.errors.requested_amount}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="provision_requested_at">
                                Fecha solicitud
                                <span className="ml-1 text-destructive">*</span>
                            </Label>
                            <DatePicker
                                id="provision_requested_at"
                                value={form.data.requested_at}
                                onChange={(v) =>
                                    form.setData('requested_at', v)
                                }
                                placeholder="Selecciona fecha"
                            />
                            <InputError message={form.errors.requested_at} />
                        </div>
                    </div>

                    <div className="grid gap-2 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="provision_received_amount">
                                Importe recibido
                            </Label>
                            <Input
                                id="provision_received_amount"
                                type="number"
                                inputMode="decimal"
                                step="0.01"
                                min="0"
                                value={form.data.received_amount}
                                onChange={(e) =>
                                    form.setData(
                                        'received_amount',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.received_amount} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="provision_received_at">
                                Fecha recepción
                            </Label>
                            <DatePicker
                                id="provision_received_at"
                                value={form.data.received_at}
                                onChange={(v) => form.setData('received_at', v)}
                                placeholder="Selecciona fecha"
                            />
                            <InputError message={form.errors.received_at} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="provision_method">Forma de pago</Label>
                        <Select
                            value={
                                form.data.payment_method === ''
                                    ? NONE
                                    : form.data.payment_method
                            }
                            onValueChange={(v) =>
                                form.setData(
                                    'payment_method',
                                    v === NONE ? '' : v,
                                )
                            }
                        >
                            <SelectTrigger id="provision_method">
                                <SelectValue placeholder="—" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={NONE}>—</SelectItem>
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
                        <Label htmlFor="provision_notes">Notas internas</Label>
                        <Textarea
                            id="provision_notes"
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
                            Registrar provisión
                        </Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>
    );
}
