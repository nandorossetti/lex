import { Eye, Lock, UserCheck } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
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
    cliente: 'border-info/40 bg-info/10 text-info',
    confidencial: 'border-destructive/40 bg-destructive/10 text-destructive',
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
        <Badge
            variant="outline"
            className={cn(CLASS_BY_VIS[visibility], className)}
            aria-label={`Visibilidad: ${label}`}
        >
            {showIcon && <Icon aria-hidden />}
            {label}
        </Badge>
    );
}
