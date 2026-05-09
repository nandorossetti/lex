import { Link } from '@inertiajs/react';
import { ChevronLeftIcon, ChevronRightIcon } from 'lucide-react';

import { buttonVariants } from '@/components/ui/button';
import {
    Pagination,
    PaginationContent,
    PaginationEllipsis,
    PaginationItem,
} from '@/components/ui/pagination';
import { cn } from '@/lib/utils';

export type PaginatedLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type Props = {
    links: PaginatedLink[];
    className?: string;
};

const HTML_ENTITIES: Record<string, string> = {
    '&laquo;': '«',
    '&raquo;': '»',
    '&amp;': '&',
};

function decodeLabel(label: string): string {
    return Object.entries(HTML_ENTITIES).reduce(
        (acc, [from, to]) => acc.replaceAll(from, to),
        label,
    );
}

/**
 * Renderiza un paginador shadcn a partir del array `links` que devuelve
 * el LengthAwarePaginator de Laravel (`{url, label, active}[]`).
 *
 * Convención Laravel: `links[0]` es Anterior y `links[links.length-1]` es
 * Siguiente. Los labels intermedios pueden ser números o `"..."`.
 *
 * Usa Inertia <Link> directamente con clases derivadas de buttonVariants
 * para evitar anidación `<a><a>` (que sería inválida si usáramos los
 * sub-componentes shadcn que ya emiten `<a>` por dentro).
 */
export function PaginationLinks({ links, className }: Props) {
    if (links.length <= 3) {
        return null;
    }

    const navItemBase = (active: boolean) =>
        cn(
            buttonVariants({
                variant: active ? 'outline' : 'ghost',
                size: 'icon',
            }),
            'min-w-9',
        );

    const navArrowBase = cn(
        buttonVariants({ variant: 'ghost', size: 'default' }),
        'gap-1 px-2.5',
    );

    return (
        <Pagination className={cn('justify-end', className)}>
            <PaginationContent>
                {links.map((link, i) => {
                    const isFirst = i === 0;
                    const isLast = i === links.length - 1;
                    const cleaned = decodeLabel(link.label).trim();

                    if (isFirst || isLast) {
                        const arrow = isFirst ? (
                            <>
                                <ChevronLeftIcon className="size-4" />
                                <span className="hidden sm:inline">
                                    Anterior
                                </span>
                            </>
                        ) : (
                            <>
                                <span className="hidden sm:inline">
                                    Siguiente
                                </span>
                                <ChevronRightIcon className="size-4" />
                            </>
                        );

                        if (!link.url) {
                            return (
                                <PaginationItem key={i}>
                                    <span
                                        aria-disabled
                                        className={cn(
                                            navArrowBase,
                                            'pointer-events-none opacity-50',
                                        )}
                                    >
                                        {arrow}
                                    </span>
                                </PaginationItem>
                            );
                        }

                        return (
                            <PaginationItem key={i}>
                                <Link
                                    href={link.url}
                                    preserveScroll
                                    aria-label={
                                        isFirst
                                            ? 'Página anterior'
                                            : 'Página siguiente'
                                    }
                                    className={navArrowBase}
                                >
                                    {arrow}
                                </Link>
                            </PaginationItem>
                        );
                    }

                    if (cleaned === '...') {
                        return (
                            <PaginationItem key={i}>
                                <PaginationEllipsis />
                            </PaginationItem>
                        );
                    }

                    if (!link.url) {
                        return (
                            <PaginationItem key={i}>
                                <span
                                    aria-disabled
                                    className={cn(
                                        navItemBase(link.active),
                                        'pointer-events-none opacity-50',
                                    )}
                                >
                                    {cleaned}
                                </span>
                            </PaginationItem>
                        );
                    }

                    return (
                        <PaginationItem key={i}>
                            <Link
                                href={link.url}
                                preserveScroll
                                aria-current={link.active ? 'page' : undefined}
                                data-active={link.active}
                                className={navItemBase(link.active)}
                            >
                                {cleaned}
                            </Link>
                        </PaginationItem>
                    );
                })}
            </PaginationContent>
        </Pagination>
    );
}
