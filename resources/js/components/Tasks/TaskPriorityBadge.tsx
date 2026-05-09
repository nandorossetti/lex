import { Badge } from '@/components/ui/badge';
import type { TaskPriority } from '@/types/tasks';

const PRIORITY_VARIANTS: Record<
    TaskPriority,
    { label: string; className: string }
> = {
    baja: {
        label: 'Baja',
        className: 'bg-muted text-muted-foreground',
    },
    normal: {
        label: 'Normal',
        className:
            'bg-blue-100 text-blue-900 dark:bg-blue-950/40 dark:text-blue-200',
    },
    alta: {
        label: 'Alta',
        className:
            'bg-amber-100 text-amber-900 dark:bg-amber-950/40 dark:text-amber-200',
    },
    urgente: {
        label: 'Urgente',
        className:
            'bg-red-100 text-red-900 dark:bg-red-950/40 dark:text-red-200',
    },
};

export function TaskPriorityBadge({
    priority,
    label,
}: {
    priority: TaskPriority | null;
    label?: string | null;
}) {
    if (!priority) {
        return <span className="text-xs text-muted-foreground">—</span>;
    }

    const variant = PRIORITY_VARIANTS[priority] ?? PRIORITY_VARIANTS.normal;

    return (
        <Badge variant="outline" className={variant.className}>
            {label ?? variant.label}
        </Badge>
    );
}
