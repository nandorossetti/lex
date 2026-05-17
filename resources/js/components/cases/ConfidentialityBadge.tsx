import { ShieldAlert, ShieldCheck } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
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
    muy_confidencial: 'border-warning/40 bg-warning/10 text-warning',
    especialmente_protegido:
        'border-transparent bg-destructive text-background dark:bg-destructive/80',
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
        <Badge
            variant="outline"
            className={cn(LEVEL_CLASSES[level], className)}
            aria-label={`Confidencialidad: ${LEVEL_LABELS[level] ?? level}`}
        >
            {showIcon && <Icon aria-hidden />}
            {LEVEL_LABELS[level] ?? level}
        </Badge>
    );
}

export const CONFIDENTIALITY_LABELS = LEVEL_LABELS;
