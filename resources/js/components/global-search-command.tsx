import { router } from '@inertiajs/react';
import { FileText, Gavel, MessageSquare, Search, Users } from 'lucide-react';
import { useEffect, useState } from 'react';

import {
    CommandDialog,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
    CommandSeparator,
} from '@/components/ui/command';
import type { SearchAutocompleteResults } from '@/types/search';

/**
 * Comando global Ctrl+K. Llama a /buscar.json con debounce 300ms y muestra
 * resultados agrupados por categoría. Al seleccionar uno, navega a su ruta.
 *
 * El servidor ya filtra por permisos: si un caso no debería verse, no aparece.
 */
export function GlobalSearchCommand() {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<SearchAutocompleteResults | null>(
        null,
    );

    useEffect(() => {
        const handler = (event: KeyboardEvent) => {
            if (
                (event.metaKey || event.ctrlKey) &&
                event.key.toLowerCase() === 'k'
            ) {
                event.preventDefault();
                setOpen((prev) => !prev);
            }

            if (event.key === 'Escape' && open) {
                setOpen(false);
            }
        };
        window.addEventListener('keydown', handler);

        return () => window.removeEventListener('keydown', handler);
    }, [open]);

    useEffect(() => {
        const trimmed = query.trim();
        let cancelled = false;

        if (trimmed.length < 2) {
            // Limpia con un microtick para evitar el set síncrono en el body
            // del effect (regla react-hooks/set-state-in-effect).
            const t = window.setTimeout(() => {
                if (!cancelled) {
                    setResults(null);
                }
            }, 0);

            return () => {
                cancelled = true;
                window.clearTimeout(t);
            };
        }

        const timer = window.setTimeout(async () => {
            try {
                const response = await fetch(
                    `/buscar.json?q=${encodeURIComponent(trimmed)}`,
                    {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                    },
                );

                if (!response.ok) {
                    if (!cancelled) {
                        setResults(null);
                    }

                    return;
                }

                const data =
                    (await response.json()) as SearchAutocompleteResults;

                if (!cancelled) {
                    setResults(data);
                }
            } catch {
                if (!cancelled) {
                    setResults(null);
                }
            }
        }, 300);

        return () => {
            cancelled = true;
            window.clearTimeout(timer);
        };
    }, [query]);

    function navigate(path: string) {
        setOpen(false);
        router.visit(path);
    }

    return (
        <CommandDialog
            open={open}
            onOpenChange={setOpen}
            title="Búsqueda global"
            description="Ctrl+K para abrir. Busca expedientes, clientes, documentos y comunicaciones."
        >
            <CommandInput
                placeholder="Número, cliente, DNI, juzgado, contenido..."
                value={query}
                onValueChange={setQuery}
            />
            <CommandList>
                <CommandEmpty>
                    {query.trim().length < 2
                        ? 'Escribe al menos 2 caracteres'
                        : 'Sin resultados.'}
                </CommandEmpty>

                {results && results.cases.length > 0 && (
                    <>
                        <CommandGroup heading="Expedientes">
                            {results.cases.map((c) => (
                                <CommandItem
                                    key={`case-${c.id}`}
                                    onSelect={() =>
                                        navigate(`/expedientes/${c.id}`)
                                    }
                                >
                                    <Gavel />
                                    <span className="font-medium">
                                        {c.number}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {c.title ?? '(sin título)'}
                                    </span>
                                </CommandItem>
                            ))}
                        </CommandGroup>
                        <CommandSeparator />
                    </>
                )}

                {results && results.clients.length > 0 && (
                    <>
                        <CommandGroup heading="Clientes">
                            {results.clients.map((c) => (
                                <CommandItem
                                    key={`client-${c.id}`}
                                    onSelect={() =>
                                        navigate(`/clientes/${c.id}`)
                                    }
                                >
                                    <Users />
                                    <span>{c.display_name}</span>
                                </CommandItem>
                            ))}
                        </CommandGroup>
                        <CommandSeparator />
                    </>
                )}

                {results && results.documents.length > 0 && (
                    <>
                        <CommandGroup heading="Documentos">
                            {results.documents.map((d) => (
                                <CommandItem
                                    key={`doc-${d.id}`}
                                    onSelect={() =>
                                        navigate(`/documentos/${d.id}`)
                                    }
                                >
                                    <FileText />
                                    <span>{d.title}</span>
                                    {d.case_number && (
                                        <span className="text-muted-foreground">
                                            {d.case_number}
                                        </span>
                                    )}
                                </CommandItem>
                            ))}
                        </CommandGroup>
                        <CommandSeparator />
                    </>
                )}

                {results && results.communications.length > 0 && (
                    <CommandGroup heading="Comunicaciones">
                        {results.communications.map((c) => (
                            <CommandItem
                                key={`comm-${c.id}`}
                                onSelect={() =>
                                    c.case_number
                                        ? navigate(`/buscar?q=${query}`)
                                        : null
                                }
                            >
                                <MessageSquare />
                                <span>{c.subject ?? '(sin asunto)'}</span>
                                {c.case_number && (
                                    <span className="text-muted-foreground">
                                        {c.case_number}
                                    </span>
                                )}
                            </CommandItem>
                        ))}
                    </CommandGroup>
                )}

                <CommandSeparator />
                <CommandGroup heading="Ir a">
                    <CommandItem onSelect={() => navigate('/buscar')}>
                        <Search />
                        Ver todos los resultados de “{query}”
                    </CommandItem>
                </CommandGroup>
            </CommandList>
        </CommandDialog>
    );
}
