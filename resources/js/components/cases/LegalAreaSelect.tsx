import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { EnumOption } from '@/types/clients';

type Props = {
    id?: string;
    value: string;
    onChange: (value: string) => void;
    options: EnumOption[];
    label?: string;
    description?: string;
    required?: boolean;
    disabled?: boolean;
    placeholder?: string;
};

/**
 * Selector de materia jurídica. Wrapper sobre shadcn Select alimentado por
 * `options.legal_areas` que entrega el backend.
 */
export function LegalAreaSelect({
    id = 'legal-area',
    value,
    onChange,
    options,
    label = 'Materia jurídica',
    description,
    required,
    disabled,
    placeholder = 'Selecciona una materia',
}: Props) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>
                {label}
                {required && <span className="ml-1 text-destructive">*</span>}
            </Label>
            <Select
                value={value || undefined}
                onValueChange={onChange}
                disabled={disabled}
            >
                <SelectTrigger
                    id={id}
                    className="w-full"
                    aria-required={required}
                >
                    <SelectValue placeholder={placeholder} />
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
