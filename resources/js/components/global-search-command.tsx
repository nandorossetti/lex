import { router } from '@inertiajs/react';
import {
    ArrowRight,
    FileText,
    Gavel,
    MessageSquare,
    Search,
    Users,
} from 'lucide-react';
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
 * Buscador global accesible desde Ctrl/⌘+K y desde el botón del
 * topbar (`GlobalSearchTrigger` despacha `lex:open-global-search`).
 *
 * Tiempo real con debounce de 200 ms sobre `/buscar.json`. El backend
 * ya filtra por permisos así que aquí solo agrupamos. La presentación
 * es deliberadamente concisa: una línea por resultado, icono pequeño,
 * número o asunto en primer plano y contexto en muted.
 */
export function GlobalSearchCommand() {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<SearchAutocompleteResults | null>(
        null,
    );
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            if (
                (event.metaKey || event.ctrlKey) &&
                event.key.toLowerCase() === 'k'
            ) {
                event.preventDefault();
                setOpen((prev) => !prev);
            }
        };
        const onOpen = () => setOpen(true);

        window.addEventListener('keydown', onKey);
        window.addEventListener('lex:open-global-search', onOpen);

        return () => {
            window.removeEventListener('keydown', onKey);
            window.removeEventListener('lex:open-global-search', onOpen);
        };
    }, []);

    useEffect(() => {
        const trimmed = query.trim();
        let cancelled = false;

        if (trimmed.length < 2) {
            const t = window.setTimeout(() => {
                if (!cancelled) {
                    setResults(null);
                    setLoading(false);
                }
            }, 0);

            return () => {
                cancelled = true;
                window.clearTimeout(t);
            };
        }

        // Diferimos el setLoading a un microtask: React Compiler
        // rechaza setState síncrono dentro de useEffect.
        const startedAt = Date.now();
        Promise.resolve().then(() => {
            if (!cancelled) {
                setLoading(true);
            }
        });

        const timer = window.setTimeout(async () => {
            void startedAt;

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
            } finally {
                if (!cancelled) {
                    setLoading(false);
                }
            }
        }, 200);

        return () => {
            cancelled = true;
            window.clearTimeout(timer);
        };
    }, [query]);

    useEffect(() => {
        if (!open) {
            const t = window.setTimeout(() => {
                setQuery('');
                setResults(null);
            }, 150);

            return () => window.clearTimeout(t);
        }

        return undefined;
    }, [open]);

    function navigate(path: string) {
        setOpen(false);
        router.visit(path);
    }

    const hasAnyResult =
        results !== null &&
        (results.cases.length > 0 ||
            results.clients.length > 0 ||
            results.documents.length > 0 ||
            results.communications.length > 0);

    return (
        <CommandDialog
            open={open}
            onOpenChange={setOpen}
            title="Búsqueda global"
            description="Busca expedientes, clientes, documentos y comunicaciones."
        >
            <CommandInput
                placeholder="Nº expediente, cliente, DNI, juzgado, asunto…"
                value={query}
                onValueChange={setQuery}
            />
            <CommandList className="max-h-[440px]">
                <CommandEmpty>
                    {query.trim().length < 2
                        ? 'Escribe al menos 2 caracteres'
                        : loading
                          ? 'Buscando…'
                          : 'Sin resultados.'}
                </CommandEmpty>

                {results && results.cases.length > 0 && (
                    <CommandGroup heading="Expedientes">
                        {results.cases.map((c) => (
                            <CommandItem
                                key={`case-${c.id}`}
                                value={`case-${c.id}-${c.number}-${c.title ?? ''}`}
                                onSelect={() =>
                                    navigate(`/expedientes/${c.id}`)
                                }
                            >
                                <Gavel />
                                <span className="font-mono text-xs">
                                    {c.number}
                                </span>
                                <span className="truncate text-muted-foreground">
                                    {c.title ?? '(sin título)'}
                                </span>
                            </CommandItem>
                        ))}
                    </CommandGroup>
                )}

                {results &&
                    results.cases.length > 0 &&
                    results.clients.length > 0 && <CommandSeparator />}

                {results && results.clients.length > 0 && (
                    <CommandGroup heading="Clientes">
                        {results.clients.map((c) => (
                            <CommandItem
                                key={`client-${c.id}`}
                                value={`client-${c.id}-${c.display_name}`}
                                onSelect={() => navigate(`/clientes/${c.id}`)}
                            >
                                <Users />
                                <span className="truncate">
                                    {c.display_name}
                                </span>
                            </CommandItem>
                        ))}
                    </CommandGroup>
                )}

                {results &&
                    results.clients.length > 0 &&
                    results.documents.length > 0 && <CommandSeparator />}

                {results && results.documents.length > 0 && (
                    <CommandGroup heading="Documentos">
                        {results.documents.map((d) => (
                            <CommandItem
                                key={`doc-${d.id}`}
                                value={`doc-${d.id}-${d.title}`}
                                onSelect={() =>
                                    navigate(`/documentos/${d.id}`)
                                }
                            >
                                <FileText />
                                <span className="truncate">{d.title}</span>
                                {d.case_number && (
                                    <span className="ml-auto font-mono text-xs text-muted-foreground">
                                        {d.case_number}
                                    </span>
                                )}
                            </CommandItem>
                        ))}
                    </CommandGroup>
                )}

                {results &&
                    results.documents.length > 0 &&
                    results.communications.length > 0 && <CommandSeparator />}

                {results && results.communications.length > 0 && (
                    <CommandGroup heading="Comunicaciones">
                        {results.communications.map((c) => (
                            <CommandItem
                                key={`comm-${c.id}`}
                                value={`comm-${c.id}-${c.subject ?? ''}`}
                                onSelect={() => {
                                    if (c.case_number) {
                                        navigate(
                                            `/buscar?q=${encodeURIComponent(query)}`,
                                        );
                                    }
                                }}
                            >
                                <MessageSquare />
                                <span className="truncate">
                                    {c.subject ?? '(sin asunto)'}
                                </span>
                                {c.case_number && (
                                    <span className="ml-auto font-mono text-xs text-muted-foreground">
                                        {c.case_number}
                                    </span>
                                )}
                            </CommandItem>
                        ))}
                    </CommandGroup>
                )}

                {hasAnyResult && <CommandSeparator />}

                {query.trim().length >= 2 && (
                    <CommandGroup>
                        <CommandItem
                            value="see-all"
                            onSelect={() =>
                                navigate(
                                    `/buscar?q=${encodeURIComponent(query)}`,
                                )
                            }
                        >
                            <Search />
                            <span>Ver todos los resultados</span>
                            <ArrowRight className="ml-auto opacity-50" />
                        </CommandItem>
                    </CommandGroup>
                )}
            </CommandList>
        </CommandDialog>
    );
}
