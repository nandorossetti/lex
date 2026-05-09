import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { ClientType, EnumOption } from '@/types/clients';

type Props = {
    id?: string;
    value: ClientType | '';
    onChange: (value: ClientType) => void;
    options: EnumOption[];
    disabled?: boolean;
    label?: string;
    description?: string;
    required?: boolean;
};

/**
 * Selector del tipo de cliente. Wrapper sobre shadcn Select que utiliza
 * los enums normalizados que devuelve el backend (`options.types`).
 */
export function ClientTypeSelector({
    id = 'client-type',
    value,
    onChange,
    options,
    disabled,
    label = 'Tipo de cliente',
    description,
    required,
}: Props) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>
                {label}
                {required && <span className="ml-1 text-destructive">*</span>}
            </Label>
            <Select
                value={value}
                onValueChange={(v) => onChange(v as ClientType)}
                disabled={disabled}
            >
                <SelectTrigger
                    id={id}
                    className="w-full"
                    aria-required={required}
                >
                    <SelectValue placeholder="Selecciona un tipo" />
                </SelectTrigger>
                <SelectContent>
                    {options.map((opt) => (
                        <SelectItem key={opt.value} value={opt.value}>
                            {opt.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            {description && (
                <p className="text-xs text-muted-foreground">{description}</p>
            )}
        </div>
    );
}
