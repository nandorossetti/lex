import { Badge } from '@/components/ui/badge';
import type { InvoiceStatus } from '@/types/finance';

const variants: Record<InvoiceStatus, { label: string; className: string }> = {
    borrador: {
        label: 'Borrador',
        className: 'bg-muted text-muted-foreground',
    },
    emitida: {
        label: 'Emitida',
        className:
            'bg-blue-100 text-blue-900 dark:bg-blue-950/40 dark:text-blue-200',
    },
    cobrada: {
        label: 'Cobrada',
        className:
            'bg-emerald-100 text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200',
    },
    anulada: {
        label: 'Anulada',
        className:
            'bg-red-100 text-red-900 dark:bg-red-950/40 dark:text-red-200',
    },
};

export function InvoiceStatusBadge({ status }: { status: InvoiceStatus }) {
    const v = variants[status] ?? variants.borrador;

    return (
        <Badge variant="outline" className={v.className}>
            {v.label}
        </Badge>
    );
}
