import { CheckCircle2, Clock, MinusCircle, TriangleAlert } from 'lucide-react';

import { Spinner } from '@/components/ui/spinner';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import type { OcrStatus } from '@/types/documents';

const LABELS: Record<OcrStatus, string> = {
    pending: 'Pendiente',
    processing: 'En proceso',
    done: 'Completado',
    failed: 'Fallido',
    skipped: 'Omitido',
};

const TOOLTIPS: Record<OcrStatus, string> = {
    pending: 'El análisis aún no ha empezado.',
    processing: 'El análisis está en curso.',
    done: 'Texto extraído. La búsqueda OCR ya está disponible.',
    failed: 'El analyzer agotó los reintentos.',
    skipped: 'OCR omitido (sin clave Claude o tipo no procesable).',
};

const CLASSES: Record<OcrStatus, string> = {
    pending: 'border-input bg-background text-muted-foreground',
    processing: 'border-transparent bg-secondary text-secondary-foreground',
    done: 'border-emerald-500/30 bg-emerald-50 text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-100',
    failed: 'border-transparent bg-destructive text-white dark:bg-destructive/80',
    skipped: 'border-input bg-muted text-muted-foreground',
};

type Props = {
    status: OcrStatus;
    showIcon?: boolean;
    className?: string;
};

export function OcrStatusBadge({ status, showIcon = true, className }: Props) {
    const label = LABELS[status] ?? status;
    const tooltip = TOOLTIPS[status] ?? '';

    const iconNode = (() => {
        if (!showIcon) {
            return null;
        }

        switch (status) {
            case 'pending':
                return <Clock className="size-3" aria-hidden />;
            case 'processing':
                return <Spinner className="size-3" />;
            case 'done':
                return <CheckCircle2 className="size-3" aria-hidden />;
            case 'failed':
                return <TriangleAlert className="size-3" aria-hidden />;
            case 'skipped':
                return <MinusCircle className="size-3" aria-hidden />;
            default:
                return null;
        }
    })();

    const badge = (
        <span
            data-slot="badge"
            className={cn(
                'inline-flex w-fit shrink-0 items-center gap-1 rounded-md border px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                CLASSES[status] ?? 'border-input text-muted-foreground',
                className,
            )}
            aria-label={`Estado OCR: ${label}`}
        >
            {iconNode}
            <span>OCR · {label}</span>
        </span>
    );

    if (!tooltip) {
        return badge;
    }

    return (
        <TooltipProvider delayDuration={200}>
            <Tooltip>
                <TooltipTrigger asChild>{badge}</TooltipTrigger>
                <TooltipContent>{tooltip}</TooltipContent>
            </Tooltip>
        </TooltipProvider>
    );
}
