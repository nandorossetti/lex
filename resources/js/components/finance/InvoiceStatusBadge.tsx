import { Badge } from '@/components/ui/badge';
import type { InvoiceStatus } from '@/types/finance';

const variants: Record<InvoiceStatus, { label: string; className: string }> = {
    borrador: {
        label: 'Borrador',
        className: 'bg-muted text-muted-foreground',
    },
    emitida: {
        label: 'Emitida',
        className: 'bg-info/15 text-info',
    },
    cobrada: {
        label: 'Cobrada',
        className: 'bg-success/15 text-success',
    },
    anulada: {
        label: 'Anulada',
        className: 'bg-destructive/15 text-destructive',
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
