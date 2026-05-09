import { ShieldAlert, ShieldCheck } from 'lucide-react';

import { cn } from '@/lib/utils';
import type { ConfidentialityLevel } from '@/types/cases';

const LEVEL_LABELS: Record<ConfidentialityLevel, string> = {
    normal: 'Normal',
    confidencial: 'Confidencial',
    muy_confidencial: 'Muy confidencial',
    especialmente_protegido: 'Especialmente protegido',
};

const LEVEL_CLASSES: Record<ConfidentialityLevel, string> = {
    normal: 'border-transparent bg-muted text-muted-foreground',
    confidencial: 'border-transparent bg-secondary text-secondary-foreground',
    muy_confidencial:
        'border-amber-500/40 bg-amber-50 text-amber-900 dark:bg-amber-950/40 dark:text-amber-100',
    especialmente_protegido:
        'border-transparent bg-destructive text-white dark:bg-destructive/80',
};

type Props = {
    level: ConfidentialityLevel;
    showIcon?: boolean;
    className?: string;
};

export function ConfidentialityBadge({
    level,
    showIcon = true,
    className,
}: Props) {
    const sensitive =
        level === 'muy_confidencial' || level === 'especialmente_protegido';
    const Icon = sensitive ? ShieldAlert : ShieldCheck;

    return (
        <span
            data-slot="badge"
            className={cn(
                'inline-flex w-fit shrink-0 items-center gap-1 rounded-md border px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                LEVEL_CLASSES[level] ?? 'border-input text-muted-foreground',
                className,
            )}
            aria-label={`Confidencialidad: ${LEVEL_LABELS[level] ?? level}`}
        >
            {showIcon && <Icon className="size-3" aria-hidden />}
            {LEVEL_LABELS[level] ?? level}
        </span>
    );
}

export const CONFIDENTIALITY_LABELS = LEVEL_LABELS;
