import { cn } from '@/lib/utils';
import type { CasePriority } from '@/types/cases';

const PRIORITY_LABELS: Record<CasePriority, string> = {
    baja: 'Baja',
    normal: 'Normal',
    alta: 'Alta',
    urgente: 'Urgente',
};

const PRIORITY_CLASSES: Record<CasePriority, string> = {
    baja: 'border-input text-muted-foreground',
    normal: 'border-transparent bg-primary/10 text-primary',
    alta: 'border-transparent bg-orange-500/15 text-orange-800 dark:text-orange-300',
    urgente:
        'border-transparent bg-destructive text-background dark:bg-destructive/80',
};

type Props = {
    priority: CasePriority;
    className?: string;
};

export function CasePriorityBadge({ priority, className }: Props) {
    return (
        <span
            data-slot="badge"
            className={cn(
                'inline-flex w-fit shrink-0 items-center justify-center gap-1 rounded-md border px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                PRIORITY_CLASSES[priority] ?? 'border-input',
                className,
            )}
            aria-label={`Prioridad: ${PRIORITY_LABELS[priority] ?? priority}`}
        >
            {PRIORITY_LABELS[priority] ?? priority}
        </span>
    );
}

export const CASE_PRIORITY_LABELS = PRIORITY_LABELS;
