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
    expenseTypes: EnumOption[];
};

type FormData = {
    amount: string;
    expense_date: string;
    expense_type: string;
    concept: string;
    paid_to: string;
    notes: string;
};

export function ExpenseForm({
    open,
    onOpenChange,
    caseId,
    expenseTypes,
}: Props) {
    const today = new Date().toISOString().slice(0, 10);

    const form = useForm<FormData>({
        amount: '',
        expense_date: today,
        expense_type: 'suplidos',
        concept: '',
        paid_to: '',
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
            expense_date: form.data.expense_date,
            expense_type: form.data.expense_type,
            concept: form.data.concept,
        };

        if (form.data.paid_to !== '') {
            payload.paid_to = form.data.paid_to;
        }

        if (form.data.notes !== '') {
            payload.notes = form.data.notes;
        }

        form.transform(() => payload);
        form.post(`/expedientes/${caseId}/gastos`, {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent className="sm:max-w-md">
                <SheetHeader>
                    <SheetTitle>Registrar gasto</SheetTitle>
                    <SheetDescription>
                        Imputa un gasto al expediente: suplido, tasa,
                        procurador, perito, etc.
                    </SheetDescription>
                </SheetHeader>

                <form onSubmit={submit} className="grid gap-4 px-4">
                    <div className="grid gap-2">
                        <Label htmlFor="expense_concept">
                            Concepto
                            <span className="ml-1 text-destructive">*</span>
                        </Label>
                        <Input
                            id="expense_concept"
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
                            <Label htmlFor="expense_amount">
                                Importe
                                <span className="ml-1 text-destructive">*</span>
                            </Label>
                            <Input
                                id="expense_amount"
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
                            <Label htmlFor="expense_date">
                                Fecha
                                <span className="ml-1 text-destructive">*</span>
                            </Label>
                            <DatePicker
                                id="expense_date"
                                value={form.data.expense_date}
                                onChange={(v) =>
                                    form.setData('expense_date', v)
                                }
                                placeholder="Selecciona fecha"
                                disableFuture
                            />
                            <InputError message={form.errors.expense_date} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="expense_type">
                            Tipo
                            <span className="ml-1 text-destructive">*</span>
                        </Label>
                        <Select
                            value={form.data.expense_type}
                            onValueChange={(v) =>
                                form.setData('expense_type', v)
                            }
                        >
                            <SelectTrigger id="expense_type">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {expenseTypes.map((t) => (
                                    <SelectItem key={t.value} value={t.value}>
                                        {t.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.expense_type} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="expense_paid_to">Pagado a</Label>
                        <Input
                            id="expense_paid_to"
                            value={form.data.paid_to}
                            onChange={(e) =>
                                form.setData('paid_to', e.target.value)
                            }
                            maxLength={255}
                        />
                        <InputError message={form.errors.paid_to} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="expense_notes">Notas</Label>
                        <Textarea
                            id="expense_notes"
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
                            Registrar gasto
                        </Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>
    );
}
