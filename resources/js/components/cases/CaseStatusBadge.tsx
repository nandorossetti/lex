import { cn } from '@/lib/utils';
import type { CaseStatus } from '@/types/cases';

const STATUS_LABELS: Record<CaseStatus, string> = {
    precliente: 'Precliente',
    pendiente_documentacion: 'Pendiente documentación',
    abierto: 'Abierto',
    en_tramite: 'En trámite',
    pendiente_juzgado: 'Pendiente juzgado',
    pendiente_cliente: 'Pendiente cliente',
    vista_senalada: 'Vista señalada',
    sentencia_dictada: 'Sentencia dictada',
    en_recurso: 'En recurso',
    en_ejecucion: 'En ejecución',
    cerrado: 'Cerrado',
    archivado: 'Archivado',
};

/**
 * Mapeo de estado → estilos visuales.
 *
 * No usamos las variantes `Badge` de shadcn directamente porque algunos
 * estados requieren color "warning" / "muted" que no existen como variantes
 * por defecto. Mantenemos los estilos en clases utilitarias coherentes con
 * el sistema de colores Tailwind / shadcn (semánticas y dark-mode aware).
 */
const STATUS_CLASSES: Record<CaseStatus, string> = {
    // Activo / inicial → primary (default)
    precliente: 'border-transparent bg-primary text-primary-foreground',
    abierto: 'border-transparent bg-primary text-primary-foreground',
    en_tramite: 'border-transparent bg-primary text-primary-foreground',

    // Pendiente / esperando algo → secondary
    pendiente_juzgado:
        'border-transparent bg-secondary text-secondary-foreground',
    pendiente_cliente:
        'border-transparent bg-secondary text-secondary-foreground',
    vista_senalada: 'border-transparent bg-secondary text-secondary-foreground',
    sentencia_dictada:
        'border-transparent bg-secondary text-secondary-foreground',
    en_recurso: 'border-transparent bg-secondary text-secondary-foreground',

    // Avanzando / outline (informativo)
    en_ejecucion: 'border-input text-foreground',

    // Cerrado / muted
    cerrado: 'border-transparent bg-muted text-muted-foreground',
    archivado: 'border-transparent bg-muted text-muted-foreground',

    // Atención requerida (warning ámbar)
    pendiente_documentacion:
        'border-amber-500/40 bg-amber-50 text-amber-900 dark:bg-amber-950/40 dark:text-amber-100',
};

type Props = {
    status: CaseStatus;
    className?: string;
};

export function CaseStatusBadge({ status, className }: Props) {
    return (
        <span
            data-slot="badge"
            className={cn(
                'inline-flex w-fit shrink-0 items-center justify-center gap-1 overflow-hidden rounded-md border px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                STATUS_CLASSES[status] ??
                    'border-transparent bg-muted text-muted-foreground',
                className,
            )}
            aria-label={`Estado: ${STATUS_LABELS[status] ?? status}`}
        >
            {STATUS_LABELS[status] ?? status}
        </span>
    );
}

export const CASE_STATUS_LABELS = STATUS_LABELS;
