import * as React from 'react';

import { cn } from '@/lib/utils';

type Props = React.HTMLAttributes<HTMLDivElement> & {
    /** Retraso de la animación en ms. Útil para staggered entrances. */
    delay?: number;
    /** Si quieres que el wrapper sea otro elemento (`section`, `header`...). */
    as?: keyof React.JSX.IntrinsicElements;
};

/**
 * Reveal sutil de entrada (fade + 8 px translateY, 350 ms quart-out).
 *
 * Usa la clase `reveal-rise` definida en `app.css`. Respeta
 * `prefers-reduced-motion` automáticamente.
 *
 * Pensado para:
 *   - Page-load choreography con stagger ligero (60-100 ms).
 *   - Secciones críticas del dashboard / informes.
 *
 * NO usar para feedback de interacción (clicks, hovers): para eso ya hay
 * transiciones en los componentes shadcn. Reveal es solo para entradas.
 */
export function Reveal({
    delay = 0,
    as: Tag = 'div',
    className,
    style,
    children,
    ...rest
}: Props) {
    const Component = Tag as React.ElementType;

    return (
        <Component
            className={cn('reveal-rise', className)}
            style={{ animationDelay: `${delay}ms`, ...style }}
            {...rest}
        >
            {children}
        </Component>
    );
}
