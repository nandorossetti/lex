import { Link } from '@inertiajs/react';
import * as React from 'react';

import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type Action = {
    label: string;
    href?: string;
    onClick?: () => void;
};

type Props = {
    /** Icono opcional (lucide-react). Va dentro de un círculo muted. */
    icon?: React.ReactNode;
    /** Título del empty state. Conciso. */
    title: string;
    /** Descripción del valor / qué aparecerá aquí. */
    description?: React.ReactNode;
    /** CTA primaria (Link Inertia o handler). */
    action?: Action;
    /** Acción secundaria (ej. limpiar filtros, ver tutorial). */
    secondary?: Action;
    /** Para variantes inline / compactas — sin padding vertical grande. */
    compact?: boolean;
    className?: string;
};

/**
 * Empty state reutilizable. Tres roles posibles:
 *
 *  1. **First use** — la entidad nunca se ha creado. Copy debe explicar
 *     valor + CTA primaria ("Crear el primer X").
 *  2. **Filtered no results** — los filtros no devuelven nada. CTA
 *     secundaria "Limpiar filtros".
 *  3. **Inline / sub-section** — empty state pequeño dentro de una pestaña
 *     o card. Usar `compact`.
 *
 * Sin emojis, sin celebración. Tono jurídico-administrativo claro.
 */
export function EmptyState({
    icon,
    title,
    description,
    action,
    secondary,
    compact = false,
    className,
}: Props) {
    return (
        <div
            className={cn(
                'flex flex-col items-center justify-center gap-3 text-center',
                compact ? 'py-6' : 'py-12',
                className,
            )}
        >
            {icon && (
                <div className="flex size-10 items-center justify-center rounded-full bg-muted text-muted-foreground">
                    {icon}
                </div>
            )}
            <div className="max-w-md space-y-1">
                <p className="font-medium">{title}</p>
                {description && (
                    <p className="text-sm text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            {(action || secondary) && (
                <div className="flex flex-wrap items-center justify-center gap-2 pt-2">
                    {action && <ActionButton action={action} />}
                    {secondary && (
                        <ActionButton action={secondary} variant="outline" />
                    )}
                </div>
            )}
        </div>
    );
}

function ActionButton({
    action,
    variant = 'default',
}: {
    action: Action;
    variant?: 'default' | 'outline';
}) {
    if (action.href) {
        return (
            <Button variant={variant} asChild>
                <Link href={action.href}>{action.label}</Link>
            </Button>
        );
    }

    return (
        <Button variant={variant} onClick={action.onClick}>
            {action.label}
        </Button>
    );
}
