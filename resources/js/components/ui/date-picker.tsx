import { format } from 'date-fns';
import { es } from 'date-fns/locale';
import { CalendarIcon } from 'lucide-react';
import * as React from 'react';
import type { DateRange } from 'react-day-picker';

import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { cn } from '@/lib/utils';

/* ----- Helpers ISO ↔ Date para integrar con formularios Inertia (string YYYY-MM-DD) ----- */

export function isoToDate(value: string | null | undefined): Date | undefined {
    if (!value) {
        return undefined;
    }

    // Permite tanto "YYYY-MM-DD" como ISO completo.
    const ymd = value.length >= 10 ? value.slice(0, 10) : value;
    const [y, m, d] = ymd.split('-').map((p) => Number.parseInt(p, 10));

    if (!y || !m || !d) {
        return undefined;
    }

    // Construye en local-time para evitar desfases de timezone con `new Date(string)`.
    return new Date(y, m - 1, d);
}

export function dateToIso(date: Date | undefined): string {
    if (!date) {
        return '';
    }

    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');

    return `${y}-${m}-${d}`;
}

/* ----- DatePicker single ----- */

type DatePickerProps = {
    /** Valor en formato `YYYY-MM-DD` (cadena vacía si no hay fecha). */
    value: string;
    /** Recibe `YYYY-MM-DD` o `''` cuando se limpia. */
    onChange: (value: string) => void;
    id?: string;
    placeholder?: string;
    disabled?: boolean;
    className?: string;
    /** Si `true`, el botón ocupa todo el ancho del contenedor. */
    fullWidth?: boolean;
    /** Atributo aria. */
    'aria-label'?: string;
    /** Solo permite seleccionar fechas anteriores o iguales a hoy. */
    disableFuture?: boolean;
    /** Solo permite seleccionar fechas futuras o iguales a hoy. */
    disablePast?: boolean;
};

export function DatePicker({
    value,
    onChange,
    id,
    placeholder = 'Selecciona una fecha',
    disabled,
    className,
    fullWidth = true,
    'aria-label': ariaLabel,
    disableFuture,
    disablePast,
}: DatePickerProps) {
    const date = isoToDate(value);

    const matchers: ((date: Date) => boolean)[] = [];

    if (disableFuture) {
        matchers.push((d) => d > new Date(new Date().setHours(23, 59, 59, 999)));
    }

    if (disablePast) {
        matchers.push((d) => d < new Date(new Date().setHours(0, 0, 0, 0)));
    }

    return (
        <Popover>
            <PopoverTrigger asChild>
                <Button
                    id={id}
                    type="button"
                    variant="outline"
                    disabled={disabled}
                    aria-label={ariaLabel ?? placeholder}
                    className={cn(
                        'justify-start text-left font-normal',
                        fullWidth ? 'w-full' : 'w-[240px]',
                        !date && 'text-muted-foreground',
                        className,
                    )}
                >
                    <CalendarIcon className="size-4" />
                    {date ? (
                        format(date, 'PPP', { locale: es })
                    ) : (
                        <span>{placeholder}</span>
                    )}
                </Button>
            </PopoverTrigger>
            <PopoverContent className="w-auto p-0" align="start">
                <Calendar
                    mode="single"
                    selected={date}
                    onSelect={(d) => onChange(dateToIso(d))}
                    autoFocus
                    locale={es}
                    captionLayout="dropdown"
                    disabled={
                        matchers.length > 0
                            ? (d) => matchers.some((m) => m(d))
                            : undefined
                    }
                />
            </PopoverContent>
        </Popover>
    );
}

/* ----- DateRangePicker ----- */

type DateRangePickerProps = {
    /** Valor del rango en formato `YYYY-MM-DD` (cadena vacía si no hay valor). */
    value: { from: string; to: string };
    /** Recibe `{from, to}` con strings vacíos si se limpian. */
    onChange: (value: { from: string; to: string }) => void;
    id?: string;
    placeholder?: string;
    disabled?: boolean;
    className?: string;
    fullWidth?: boolean;
    'aria-label'?: string;
    /** Número de meses visibles. Por defecto 2. */
    numberOfMonths?: number;
};

export function DateRangePicker({
    value,
    onChange,
    id,
    placeholder = 'Rango de fechas',
    disabled,
    className,
    fullWidth = false,
    'aria-label': ariaLabel,
    numberOfMonths = 2,
}: DateRangePickerProps) {
    const range: DateRange | undefined =
        value.from || value.to
            ? {
                  from: isoToDate(value.from),
                  to: isoToDate(value.to),
              }
            : undefined;

    const handleSelect = (next: DateRange | undefined) => {
        onChange({
            from: dateToIso(next?.from),
            to: dateToIso(next?.to),
        });
    };

    return (
        <Popover>
            <PopoverTrigger asChild>
                <Button
                    id={id}
                    type="button"
                    variant="outline"
                    disabled={disabled}
                    aria-label={ariaLabel ?? placeholder}
                    className={cn(
                        'justify-start text-left font-normal',
                        fullWidth ? 'w-full' : 'w-[280px]',
                        !range?.from && 'text-muted-foreground',
                        className,
                    )}
                >
                    <CalendarIcon className="size-4" />
                    {range?.from ? (
                        range.to ? (
                            <>
                                {format(range.from, 'd MMM y', { locale: es })}{' '}
                                –{' '}
                                {format(range.to, 'd MMM y', { locale: es })}
                            </>
                        ) : (
                            format(range.from, 'd MMM y', { locale: es })
                        )
                    ) : (
                        <span>{placeholder}</span>
                    )}
                </Button>
            </PopoverTrigger>
            <PopoverContent className="w-auto p-0" align="start">
                <Calendar
                    autoFocus
                    mode="range"
                    defaultMonth={range?.from}
                    selected={range}
                    onSelect={handleSelect}
                    numberOfMonths={numberOfMonths}
                    locale={es}
                    captionLayout="dropdown"
                />
            </PopoverContent>
        </Popover>
    );
}
