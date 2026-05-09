/**
 * Stepper visual para una importación. Muestra fases:
 *   Subido → Validado → En ejecución → Completado | Con incidencias.
 *
 * El estado activo se calcula a partir de `status` y `error_rows`.
 */
import { AlertTriangle, Check, Circle, Loader2 } from 'lucide-react';

import { cn } from '@/lib/utils';
import type { ImportStatus } from '@/types/imports';

type Step = {
    key: 'uploaded' | 'validated' | 'executing' | 'completed';
    label: string;
};

const STEPS: Step[] = [
    { key: 'uploaded', label: 'Subido' },
    { key: 'validated', label: 'Validado' },
    { key: 'executing', label: 'En ejecución' },
    { key: 'completed', label: 'Completado' },
];

type Props = {
    status: ImportStatus | string;
    errorRows: number;
};

function statusIndex(status: string): number {
    switch (status) {
        case 'uploaded':
            return 0;
        case 'validating':
        case 'validated':
            return 1;
        case 'executing':
            return 2;
        case 'completed':
        case 'failed':
            return 3;
        default:
            return 0;
    }
}

export function ImportStepper({ status, errorRows }: Props) {
    const activeIndex = statusIndex(status);
    const finished = status === 'completed' || status === 'failed';
    const failed = status === 'failed' || (finished && errorRows > 0);

    return (
        <ol
            className="flex w-full items-center gap-2"
            aria-label="Progreso de la importación"
        >
            {STEPS.map((step, idx) => {
                const isActive = idx === activeIndex && !finished;
                const isDone = idx < activeIndex || finished;
                const isLast = idx === STEPS.length - 1;
                const showFailed = failed && isLast;

                return (
                    <li
                        key={step.key}
                        className={cn(
                            'flex flex-1 items-center gap-2 rounded-md border px-3 py-2 text-xs',
                            isActive &&
                                'border-primary bg-primary/5 text-foreground',
                            isDone &&
                                !isActive &&
                                !showFailed &&
                                'border-emerald-500/40 bg-emerald-50 text-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-100',
                            showFailed &&
                                'border-amber-500/40 bg-amber-50 text-amber-900 dark:bg-amber-950/30 dark:text-amber-100',
                            !isActive &&
                                !isDone &&
                                !showFailed &&
                                'text-muted-foreground',
                        )}
                    >
                        <span aria-hidden className="shrink-0">
                            {showFailed ? (
                                <AlertTriangle className="size-4" />
                            ) : isDone ? (
                                <Check className="size-4" />
                            ) : isActive ? (
                                <Loader2 className="size-4 animate-spin" />
                            ) : (
                                <Circle className="size-4" />
                            )}
                        </span>
                        <span className="truncate">
                            {showFailed
                                ? errorRows > 0
                                    ? 'Con incidencias'
                                    : 'Fallida'
                                : step.label}
                        </span>
                    </li>
                );
            })}
        </ol>
    );
}
