import { Search } from 'lucide-react';
import { useEffect, useState } from 'react';

import { Button } from '@/components/ui/button';

/**
 * Trigger visible del buscador global. Despacha un evento custom que
 * `GlobalSearchCommand` escucha para abrir el CommandDialog. Detectamos
 * la plataforma para mostrar ⌘K en macOS y Ctrl+K en el resto.
 */
export function GlobalSearchTrigger() {
    const [isMac, setIsMac] = useState(false);

    useEffect(() => {
        const t = window.setTimeout(() => {
            setIsMac(/Mac|iPhone|iPad/i.test(navigator.platform));
        }, 0);

        return () => window.clearTimeout(t);
    }, []);

    return (
        <Button
            type="button"
            variant="outline"
            size="sm"
            className="text-muted-foreground hover:text-foreground gap-2 px-2.5"
            onClick={() =>
                window.dispatchEvent(new CustomEvent('lex:open-global-search'))
            }
            aria-label="Búsqueda global"
        >
            <Search className="size-4" aria-hidden />
            <span className="hidden text-sm sm:inline">Buscar…</span>
            <kbd className="ml-1 hidden items-center gap-0.5 rounded border bg-muted px-1.5 py-0.5 font-mono text-[10px] text-muted-foreground sm:inline-flex">
                {isMac ? '⌘' : 'Ctrl'} K
            </kbd>
        </Button>
    );
}
