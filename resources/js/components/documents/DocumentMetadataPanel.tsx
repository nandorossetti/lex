import { Sparkles } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { EnumOption } from '@/types/clients';
import type {
    DocumentMetadata,
    DocumentType,
    OcrStatus,
} from '@/types/documents';

type Props = {
    metadata: DocumentMetadata | null | undefined;
    ocrStatus: OcrStatus;
    documentTypeOptions?: EnumOption[];
};

function findTypeLabel(
    value: string | null | undefined,
    options?: EnumOption[],
): string | null {
    if (!value) {
        return null;
    }

    if (!options || options.length === 0) {
        return value;
    }

    return options.find((o) => o.value === value)?.label ?? value;
}

function normalizeDate(raw: string | { value: string; label?: string }): {
    label: string;
} {
    if (typeof raw === 'string') {
        try {
            const parsed = new Date(raw);

            if (!Number.isNaN(parsed.getTime())) {
                return { label: parsed.toLocaleDateString('es-ES') };
            }
        } catch {
            // ignore
        }

        return { label: raw };
    }

    return { label: raw.label ?? raw.value };
}

function normalizeParty(raw: string | { name: string; role?: string }): {
    name: string;
    role?: string;
} {
    if (typeof raw === 'string') {
        return { name: raw };
    }

    return raw;
}

function normalizeAmount(
    raw: string | number | { value: number | string; concept?: string },
): { label: string; concept?: string } {
    if (typeof raw === 'string') {
        return { label: raw };
    }

    if (typeof raw === 'number') {
        return { label: raw.toLocaleString('es-ES') };
    }

    return {
        label:
            typeof raw.value === 'number'
                ? raw.value.toLocaleString('es-ES')
                : String(raw.value),
        concept: raw.concept,
    };
}

/**
 * Panel con las sugerencias generadas por el analyzer documental
 * (Anthropic Haiku 4.5). Es informativo: jamás sustituye al criterio
 * humano. Por eso destacamos el disclaimer.
 *
 * Solo se renderiza si hay metadata útil y el OCR ha terminado. Para
 * cualquier otro estado (pending/processing/failed/skipped) o ausencia
 * de metadata, devolvemos `null` para evitar ruido en la página.
 */
export function DocumentMetadataPanel({
    metadata,
    ocrStatus,
    documentTypeOptions,
}: Props) {
    if (ocrStatus !== 'done') {
        return null;
    }

    if (!metadata) {
        return null;
    }

    const suggestedTypeLabel = findTypeLabel(
        metadata.suggested_type as DocumentType | string | null | undefined,
        documentTypeOptions,
    );

    const dates = (metadata.dates ?? []).map(normalizeDate);
    const parties = (metadata.parties ?? []).map(normalizeParty);
    const amounts = (metadata.amounts ?? []).map(normalizeAmount);

    const hasContent =
        Boolean(suggestedTypeLabel) ||
        dates.length > 0 ||
        parties.length > 0 ||
        amounts.length > 0;

    if (!hasContent) {
        return null;
    }

    return (
        <Card className="border-amber-200 bg-amber-50/40 dark:border-amber-900/40 dark:bg-amber-950/20">
            <CardHeader className="space-y-2">
                <CardTitle className="flex items-center gap-2 text-base">
                    <Sparkles className="size-4 text-amber-600" aria-hidden />
                    Sugerencias del analyzer
                </CardTitle>
                <p className="text-xs text-amber-900 dark:text-amber-100">
                    Sugerencias generadas por IA. Verifícalas antes de actuar.
                </p>
            </CardHeader>
            <CardContent className="grid gap-4 text-sm">
                {suggestedTypeLabel && (
                    <Field label="Tipo sugerido">
                        <Badge variant="secondary">{suggestedTypeLabel}</Badge>
                    </Field>
                )}

                {dates.length > 0 && (
                    <Field label="Fechas detectadas">
                        <ul className="flex flex-wrap gap-1.5">
                            {dates.map((d, i) => (
                                <li key={i}>
                                    <Badge variant="outline">{d.label}</Badge>
                                </li>
                            ))}
                        </ul>
                    </Field>
                )}

                {parties.length > 0 && (
                    <Field label="Partes detectadas">
                        <ul className="space-y-1">
                            {parties.map((p, i) => (
                                <li key={i} className="text-sm">
                                    <span className="font-medium">
                                        {p.name}
                                    </span>
                                    {p.role && (
                                        <span className="ml-2 text-xs text-muted-foreground">
                                            ({p.role})
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </Field>
                )}

                {amounts.length > 0 && (
                    <Field label="Importes detectados">
                        <ul className="space-y-1">
                            {amounts.map((a, i) => (
                                <li key={i} className="text-sm">
                                    <span className="font-mono">{a.label}</span>
                                    {a.concept && (
                                        <span className="ml-2 text-xs text-muted-foreground">
                                            {a.concept}
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </Field>
                )}
            </CardContent>
        </Card>
    );
}

function Field({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div>
            <p className="mb-1 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {label}
            </p>
            <div>{children}</div>
        </div>
    );
}
