import axios from 'axios';
import { Check, ChevronsUpDown, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { Button } from '@/components/ui/button';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import { Label } from '@/components/ui/label';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import type { ClientAutocompleteResult } from '@/types/cases';

type Props = {
    id?: string;
    label?: string;
    /** ID del cliente seleccionado (controlado por el padre). */
    value: number | null;
    /** Etiqueta del cliente seleccionado para mostrar antes de abrir el popover. */
    valueLabel?: string | null;
    onChange: (id: number | null, label: string | null) => void;
    required?: boolean;
    disabled?: boolean;
    description?: string;
    placeholder?: string;
};

const DEBOUNCE_MS = 400;

/**
 * Combobox asíncrono para seleccionar un cliente.
 *
 * - Busca contra `/clientes/buscar?q=` (mín. 2 caracteres en backend).
 * - Debounced 400 ms con AbortController para descartar respuestas obsoletas.
 * - Si el padre nos pasa `valueLabel`, lo mostramos en el botón sin necesidad
 *   de cargar la opción del backend (modo edición).
 */
export function ClientCombobox({
    id = 'client-combobox',
    label = 'Cliente',
    value,
    valueLabel,
    onChange,
    required,
    disabled,
    description,
    placeholder = 'Buscar por nombre, razón social o DNI/NIF…',
}: Props) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<ClientAutocompleteResult[]>([]);
    const [loading, setLoading] = useState(false);
    const abortRef = useRef<AbortController | null>(null);

    useEffect(() => {
        if (!open) {
            return;
        }

        const term = query.trim();

        if (term.length < 2) {
            return;
        }

        const handle = window.setTimeout(() => {
            abortRef.current?.abort();
            const controller = new AbortController();
            abortRef.current = controller;
            setLoading(true);

            axios
                .get<ClientAutocompleteResult[]>('/clientes/buscar', {
                    params: { q: term },
                    signal: controller.signal,
                    withCredentials: true,
                    headers: { Accept: 'application/json' },
                })
                .then((response) => {
                    setResults(response.data ?? []);
                    setLoading(false);
                })
                .catch((error: unknown) => {
                    if (axios.isCancel(error)) {
                        return;
                    }

                    setResults([]);
                    setLoading(false);
                });
        }, DEBOUNCE_MS);

        return () => {
            window.clearTimeout(handle);
        };
    }, [open, query]);

    const handleOpenChange = (next: boolean) => {
        if (!next) {
            // Cerrar: cancelar fetch en curso y limpiar resultados antes de
            // ocultar el popover, así evitamos un setState dentro de un effect.
            abortRef.current?.abort();
            setQuery('');
            setResults([]);
            setLoading(false);
        }

        setOpen(next);
    };

    const handleSelect = (result: ClientAutocompleteResult) => {
        onChange(result.id, result.display_name);
        handleOpenChange(false);
    };

    const handleClear = () => {
        onChange(null, null);
    };

    // Cuando empezamos a escribir y aún no llegan resultados nuevos, si el
    // término es < 2 chars ya no consultaremos al backend; vaciamos cualquier
    // resultado anterior usando un derived state para evitar setState en effect.
    const showResults = open && query.trim().length >= 2 ? results : [];

    const buttonLabel = valueLabel ?? (value ? `Cliente #${value}` : '');

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>
                {label}
                {required && <span className="ml-1 text-destructive">*</span>}
            </Label>
            <Popover open={open} onOpenChange={handleOpenChange}>
                <PopoverTrigger asChild>
                    <Button
                        type="button"
                        id={id}
                        variant="outline"
                        role="combobox"
                        aria-expanded={open}
                        aria-required={required}
                        disabled={disabled}
                        className={cn(
                            'w-full justify-between font-normal',
                            !buttonLabel && 'text-muted-foreground',
                        )}
                    >
                        <span className="truncate">
                            {buttonLabel || 'Selecciona un cliente'}
                        </span>
                        <span className="ml-2 inline-flex items-center gap-1">
                            {value !== null && !disabled && (
                                <X
                                    className="size-3.5 opacity-60 hover:opacity-100"
                                    aria-label="Quitar cliente"
                                    onClick={(e) => {
                                        e.stopPropagation();
                                        handleClear();
                                    }}
                                />
                            )}
                            <ChevronsUpDown
                                className="size-4 opacity-50"
                                aria-hidden
                            />
                        </span>
                    </Button>
                </PopoverTrigger>
                <PopoverContent
                    className="w-(--radix-popover-trigger-width) min-w-[320px] p-0"
                    align="start"
                >
                    <Command shouldFilter={false}>
                        <CommandInput
                            value={query}
                            onValueChange={setQuery}
                            placeholder={placeholder}
                            aria-label="Buscar cliente"
                        />
                        <CommandList>
                            {loading && (
                                <div className="flex items-center gap-2 px-3 py-3 text-xs text-muted-foreground">
                                    <Spinner className="size-3" /> Buscando…
                                </div>
                            )}
                            {!loading && query.trim().length < 2 && (
                                <div className="px-3 py-6 text-center text-xs text-muted-foreground">
                                    Escribe al menos 2 caracteres para buscar.
                                </div>
                            )}
                            {!loading &&
                                query.trim().length >= 2 &&
                                showResults.length === 0 && (
                                    <CommandEmpty>
                                        No se han encontrado clientes con ese
                                        criterio.
                                    </CommandEmpty>
                                )}
                            {showResults.length > 0 && (
                                <CommandGroup heading="Resultados">
                                    {showResults.map((result) => (
                                        <CommandItem
                                            key={result.id}
                                            value={`${result.id}`}
                                            onSelect={() =>
                                                handleSelect(result)
                                            }
                                            className="flex items-center gap-2"
                                        >
                                            <Check
                                                className={cn(
                                                    'size-4',
                                                    value === result.id
                                                        ? 'opacity-100'
                                                        : 'opacity-0',
                                                )}
                                                aria-hidden
                                            />
                                            <span className="flex flex-1 flex-col">
                                                <span className="text-sm">
                                                    {result.display_name}
                                                </span>
                                                {result.document_number_redacted && (
                                                    <span className="font-mono text-xs text-muted-foreground">
                                                        {
                                                            result.document_number_redacted
                                                        }
                                                    </span>
                                                )}
                                            </span>
                                        </CommandItem>
                                    ))}
                                </CommandGroup>
                            )}
                        </CommandList>
                    </Command>
                </PopoverContent>
            </Popover>
            {description && (
                <p className="text-xs text-muted-foreground">{description}</p>
            )}
        </div>
    );
}
