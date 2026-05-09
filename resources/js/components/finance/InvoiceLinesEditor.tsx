import { Trash2 } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { InvoiceLineDraft } from '@/types/finance';

const TAX_RATES = ['0', '4', '10', '21'];
const WITHHOLDING_RATES = ['0', '7', '15', '19'];

type Props = {
    lines: InvoiceLineDraft[];
    onChange: (next: InvoiceLineDraft[]) => void;
    /** Errores del backend keyed por `lines.{i}.{campo}`. */
    errors?: Record<string, string>;
};

export function InvoiceLinesEditor({ lines, onChange, errors }: Props) {
    const update = (index: number, partial: Partial<InvoiceLineDraft>) => {
        const next = lines.map((line, i) =>
            i === index ? { ...line, ...partial } : line,
        );
        onChange(next);
    };

    const remove = (index: number) => {
        onChange(lines.filter((_, i) => i !== index));
    };

    const add = () => {
        onChange([
            ...lines,
            {
                description: '',
                quantity: '1',
                unit_price: '',
                tax_rate: '21',
                withholding_rate: '0',
            },
        ]);
    };

    return (
        <div className="space-y-3">
            {lines.length === 0 ? (
                <p className="rounded-md border border-dashed py-6 text-center text-xs text-muted-foreground">
                    Añade al menos una línea para crear la factura.
                </p>
            ) : (
                lines.map((line, i) => (
                    <div
                        key={i}
                        className="grid gap-2 rounded-md border p-3 md:grid-cols-[2fr_1fr_1fr_1fr_1fr_auto]"
                    >
                        <div className="grid gap-1">
                            <Label htmlFor={`line_${i}_description`}>
                                Concepto
                            </Label>
                            <Input
                                id={`line_${i}_description`}
                                value={line.description}
                                onChange={(e) =>
                                    update(i, { description: e.target.value })
                                }
                                maxLength={500}
                            />
                            {errors?.[`lines.${i}.description`] && (
                                <p className="text-xs text-destructive">
                                    {errors[`lines.${i}.description`]}
                                </p>
                            )}
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor={`line_${i}_quantity`}>Cant.</Label>
                            <Input
                                id={`line_${i}_quantity`}
                                type="number"
                                inputMode="decimal"
                                step="0.01"
                                min="0.01"
                                value={line.quantity}
                                onChange={(e) =>
                                    update(i, { quantity: e.target.value })
                                }
                            />
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor={`line_${i}_unit_price`}>
                                Precio
                            </Label>
                            <Input
                                id={`line_${i}_unit_price`}
                                type="number"
                                inputMode="decimal"
                                step="0.01"
                                min="0"
                                value={line.unit_price}
                                onChange={(e) =>
                                    update(i, { unit_price: e.target.value })
                                }
                            />
                        </div>
                        <div className="grid gap-1">
                            <Label>IVA %</Label>
                            <Select
                                value={line.tax_rate}
                                onValueChange={(v) =>
                                    update(i, { tax_rate: v })
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {TAX_RATES.map((r) => (
                                        <SelectItem key={r} value={r}>
                                            {r}%
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-1">
                            <Label>Retención %</Label>
                            <Select
                                value={line.withholding_rate}
                                onValueChange={(v) =>
                                    update(i, { withholding_rate: v })
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {WITHHOLDING_RATES.map((r) => (
                                        <SelectItem key={r} value={r}>
                                            {r}%
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="flex items-end">
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => remove(i)}
                                aria-label="Eliminar línea"
                            >
                                <Trash2 className="size-4" />
                            </Button>
                        </div>
                    </div>
                ))
            )}
            <Button type="button" variant="outline" size="sm" onClick={add}>
                Añadir línea
            </Button>
        </div>
    );
}
