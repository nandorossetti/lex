import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { EnumOption } from '@/types/clients';
import type { DocumentType } from '@/types/documents';

type Props = {
    id?: string;
    value: DocumentType | '';
    onChange: (value: DocumentType | '') => void;
    options: EnumOption[];
    required?: boolean;
    label?: string;
    placeholder?: string;
    description?: string;
};

/**
 * Wrapper sobre shadcn `Select` para elegir el tipo documental.
 * Usa los mismos labels que el backend devuelve en `options.document_types`.
 */
export function DocumentTypeSelect({
    id = 'document_type',
    value,
    onChange,
    options,
    required,
    label = 'Tipo documental',
    placeholder = 'Selecciona un tipo',
    description,
}: Props) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>
                {label}
                {required && <span className="ml-1 text-destructive">*</span>}
            </Label>
            <Select
                value={value || undefined}
                onValueChange={(v) => onChange(v as DocumentType)}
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
