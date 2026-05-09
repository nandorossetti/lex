import { Eye, Lock, UserCheck } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

import { cn } from '@/lib/utils';
import type { CommunicationVisibility } from '@/types/communications';

const ICON_BY_VIS: Record<CommunicationVisibility, LucideIcon> = {
    interna: Eye,
    cliente: UserCheck,
    confidencial: Lock,
};

const LABEL_BY_VIS: Record<CommunicationVisibility, string> = {
    interna: 'Interna',
    cliente: 'Cliente',
    confidencial: 'Confidencial',
};

const CLASS_BY_VIS: Record<CommunicationVisibility, string> = {
    interna: 'border-input bg-muted text-muted-foreground',
    cliente:
        'border-sky-500/40 bg-sky-50 text-sky-900 dark:bg-sky-950/40 dark:text-sky-100',
    confidencial:
        'border-red-500/40 bg-red-50 text-red-900 dark:bg-red-950/40 dark:text-red-100',
};

type Props = {
    visibility: CommunicationVisibility;
    showIcon?: boolean;
    className?: string;
};

export function CommunicationVisibilityBadge({
    visibility,
    showIcon = true,
    className,
}: Props) {
    const Icon = ICON_BY_VIS[visibility] ?? Eye;
    const label = LABEL_BY_VIS[visibility] ?? visibility;

    return (
        <span
            data-slot="badge"
            className={cn(
                'inline-flex w-fit shrink-0 items-center gap-1 rounded-md border px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                CLASS_BY_VIS[visibility] ??
                    'border-input text-muted-foreground',
                className,
            )}
            aria-label={`Visibilidad: ${label}`}
        >
            {showIcon && <Icon className="size-3" aria-hidden />}
            {label}
        </span>
    );
}
