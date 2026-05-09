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
import type { CourtAutocompleteResult } from '@/types/cases';

type Props = {
    id?: string;
    label?: string;
    value: number | null;
    valueLabel?: string | null;
    onChange: (id: number | null, label: string | null) => void;
    required?: boolean;
    disabled?: boolean;
    description?: string;
    placeholder?: string;
};

const DEBOUNCE_MS = 300;

/**
 * Combobox asíncrono para juzgados (catálogo público interno).
 *
 * - Endpoint: GET /juzgados/buscar?q= — devuelve hasta 20 resultados
 *   independientemente de la longitud del término (al ser catálogo).
 * - Debounced 300 ms con AbortController.
 */
export function CourtCombobox({
    id = 'court-combobox',
    label = 'Juzgado',
    value,
    valueLabel,
    onChange,
    required,
    disabled,
    description,
    placeholder = 'Buscar por nombre o ciudad…',
}: Props) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<CourtAutocompleteResult[]>([]);
    const [loading, setLoading] = useState(false);
    const abortRef = useRef<AbortController | null>(null);

    useEffect(() => {
        if (!open) {
            return;
        }

        const handle = window.setTimeout(() => {
            abortRef.current?.abort();
            const controller = new AbortController();
            abortRef.current = controller;
            setLoading(true);

            axios
                .get<CourtAutocompleteResult[]>('/juzgados/buscar', {
                    params: { q: query.trim() },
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
            abortRef.current?.abort();
            setQuery('');
            setResults([]);
            setLoading(false);
        }

        setOpen(next);
    };

    const handleSelect = (result: CourtAutocompleteResult) => {
        const labelText = result.city
            ? `${result.name} (${result.city})`
            : result.name;
        onChange(result.id, labelText);
        handleOpenChange(false);
    };

    const handleClear = () => {
        onChange(null, null);
    };

    const buttonLabel = valueLabel ?? (value ? `Juzgado #${value}` : '');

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
                            {buttonLabel || 'Selecciona un juzgado'}
                        </span>
                        <span className="ml-2 inline-flex items-center gap-1">
                            {value !== null && !disabled && (
                                <X
                                    className="size-3.5 opacity-60 hover:opacity-100"
                                    aria-label="Quitar juzgado"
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
                            aria-label="Buscar juzgado"
                        />
                        <CommandList>
                            {loading && (
                                <div className="flex items-center gap-2 px-3 py-3 text-xs text-muted-foreground">
                                    <Spinner className="size-3" /> Buscando…
                                </div>
                            )}
                            {!loading && results.length === 0 && (
                                <CommandEmpty>
                                    No se han encontrado juzgados.
                                </CommandEmpty>
                            )}
                            {results.length > 0 && (
                                <CommandGroup heading="Resultados">
                                    {results.map((result) => (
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
                                                    {result.name}
                                                </span>
                                                {(result.city ||
                                                    result.jurisdiction) && (
                                                    <span className="text-xs text-muted-foreground">
                                                        {[
                                                            result.city,
                                                            result.jurisdiction,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(' · ')}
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
