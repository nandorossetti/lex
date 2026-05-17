import {
    FileText,
    MessageCircle,
    MessageSquareText,
    Phone,
    StickyNote,
    Users,
    Video,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { CommunicationType } from '@/types/communications';

const ICON_BY_TYPE: Record<CommunicationType, LucideIcon> = {
    llamada: Phone,
    email: MessageSquareText,
    reunion: Users,
    whatsapp: MessageCircle,
    burofax: FileText,
    carta: FileText,
    videollamada: Video,
    comparecencia: Users,
    nota_interna: StickyNote,
    otro: MessageCircle,
};

const LABEL_BY_TYPE: Record<CommunicationType, string> = {
    llamada: 'Llamada',
    email: 'Email',
    reunion: 'Reunión',
    whatsapp: 'WhatsApp',
    burofax: 'Burofax',
    carta: 'Carta',
    videollamada: 'Videollamada',
    comparecencia: 'Comparecencia',
    nota_interna: 'Nota interna',
    otro: 'Otro',
};

type Props = {
    type: CommunicationType;
    label?: string;
    showIcon?: boolean;
    className?: string;
};

export function CommunicationTypeBadge({
    type,
    label,
    showIcon = true,
    className,
}: Props) {
    const Icon = ICON_BY_TYPE[type] ?? MessageCircle;
    const text = label ?? LABEL_BY_TYPE[type] ?? type;

    return (
        <Badge
            variant="outline"
            className={cn('border-input bg-muted/40', className)}
            aria-label={`Tipo: ${text}`}
        >
            {showIcon && <Icon aria-hidden />}
            {text}
        </Badge>
    );
}
