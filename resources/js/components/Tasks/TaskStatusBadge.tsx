import { Badge } from '@/components/ui/badge';
import type { TaskStatus } from '@/types/tasks';

const STATUS_VARIANTS: Record<
    TaskStatus,
    { label: string; className: string }
> = {
    pendiente: {
        label: 'Pendiente',
        className:
            'bg-amber-100 text-amber-900 dark:bg-amber-950/40 dark:text-amber-200',
    },
    en_curso: {
        label: 'En curso',
        className:
            'bg-blue-100 text-blue-900 dark:bg-blue-950/40 dark:text-blue-200',
    },
    bloqueada: {
        label: 'Bloqueada',
        className:
            'bg-red-100 text-red-900 dark:bg-red-950/40 dark:text-red-200',
    },
    en_revision: {
        label: 'En revisión',
        className:
            'bg-violet-100 text-violet-900 dark:bg-violet-950/40 dark:text-violet-200',
    },
    completada: {
        label: 'Completada',
        className:
            'bg-emerald-100 text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200',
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
