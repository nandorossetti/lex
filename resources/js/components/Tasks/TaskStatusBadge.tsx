import { Badge } from '@/components/ui/badge';
import type { TaskStatus } from '@/types/tasks';

const STATUS_VARIANTS: Record<
    TaskStatus,
    { label: string; className: string }
> = {
    pendiente: {
        label: 'Pendiente',
        className: 'bg-warning/15 text-warning',
    },
    en_curso: {
        label: 'En curso',
        className: 'bg-info/15 text-info',
    },
    bloqueada: {
        label: 'Bloqueada',
        className: 'bg-destructive/15 text-destructive',
    },
    en_revision: {
        label: 'En revisión',
        className:
            'bg-violet-100 text-violet-900 dark:bg-violet-950/40 dark:text-violet-200',
    },
    completada: {
        label: 'Completada',
        className: 'bg-success/15 text-success',
    },
    cancelada: {
        label: 'Cancelada',
        className: 'bg-muted text-muted-foreground',
    },
};

export function TaskStatusBadge({
    status,
    label,
}: {
    status: TaskStatus | null;
    label?: string | null;
}) {
    if (!status) {
        return <span className="text-xs text-muted-foreground">—</span>;
    }

    const variant = STATUS_VARIANTS[status] ?? STATUS_VARIANTS.pendiente;

    return (
        <Badge variant="outline" className={variant.className}>
            {label ?? variant.label}
        </Badge>
    );
}
