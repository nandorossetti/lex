import { ArrowDownLeft, ArrowUpRight, RotateCcw } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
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
    entrante: 'border-success/40 bg-success/10 text-success',
    saliente: 'border-info/40 bg-info/10 text-info',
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
        <Badge
            variant="outline"
            className={cn(CLASS_BY_DIRECTION[direction], className)}
            aria-label={`Dirección: ${label}`}
        >
            {showIcon && <Icon aria-hidden />}
            {label}
        </Badge>
    );
}
