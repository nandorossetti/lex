import { ArrowDownLeft, ArrowUpRight, RotateCcw } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

import { cn } from '@/lib/utils';
import type { CommunicationDirection } from '@/types/communications';

const ICON_BY_DIRECTION: Record<CommunicationDirection, LucideIcon> = {
    entrante: ArrowDownLeft,
    saliente: ArrowUpRight,
    interna: RotateCcw,
};

const LABEL_BY_DIRECTION: Record<CommunicationDirection, string> = {
    entrante: 'Entrante',
    saliente: 'Saliente',
    interna: 'Interna',
};

const CLASS_BY_DIRECTION: Record<CommunicationDirection, string> = {
    entrante: 'border-success/40 bg-success/10 text-success   ',
    saliente: 'border-info/40 bg-info/10 text-info   ',
    interna: 'border-input bg-muted text-muted-foreground',
};

type Props = {
    direction: CommunicationDirection;
    showIcon?: boolean;
    className?: string;
};

export function CommunicationDirectionBadge({
    direction,
    showIcon = true,
    className,
}: Props) {
    const Icon = ICON_BY_DIRECTION[direction] ?? RotateCcw;
    const label = LABEL_BY_DIRECTION[direction] ?? direction;

    return (
        <span
            data-slot="badge"
            className={cn(
                'inline-flex w-fit shrink-0 items-center gap-1 rounded-md border px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                CLASS_BY_DIRECTION[direction] ??
                    'border-input text-muted-foreground',
                className,
            )}
            aria-label={`Dirección: ${label}`}
        >
            {showIcon && <Icon className="size-3" aria-hidden />}
            {label}
        </span>
    );
}
