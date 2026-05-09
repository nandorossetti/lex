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
        className: 'bg-info/15 text-info',
    },
    alta: {
        label: 'Alta',
        className: 'bg-warning/15 text-warning',
    },
    urgente: {
        label: 'Urgente',
        className: 'bg-destructive/15 text-destructive',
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
