import { Head, router } from '@inertiajs/react';
import { Bell, BellOff, Check } from 'lucide-react';
import { useState } from 'react';

import Heading from '@/components/heading';
import { Reveal } from '@/components/reveal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { markRead } from '@/routes/notifications';
import type { BreadcrumbItem } from '@/types';

/**
 * Una notificación tal como la entrega `Notifications\IndexController`.
 * `data` es el payload arbitrario de la notificación de base de datos;
 * lo tipamos como registro de `unknown` y leemos campos conocidos con
 * narrowing en vez de `any`.
 */
type NotificationItem = {
    id: string;
    type: string;
    data: Record<string, unknown>;
    read_at: string | null;
    created_at: string | null;
};

type Props = {
    notifications: NotificationItem[];
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Notificaciones', href: '/notificaciones' },
];

/** Lee una propiedad de `data` solo si es una cadena no vacía. */
function readString(data: Record<string, unknown>, key: string): string | null {
    const value = data[key];

    if (typeof value === 'string' && value.trim() !== '') {
        return value;
    }

    return null;
}

/**
 * Título legible: usa `data.title` y, si no, deriva una etiqueta del
 * `type` (p. ej. `App\Notifications\ReminderDue` → "Reminder due").
 */
function notificationTitle(n: NotificationItem): string {
    const explicit = readString(n.data, 'title');

    if (explicit) {
        return explicit;
    }

    const shortType = n.type.split('\\').pop() ?? n.type;

    return (
        shortType
            .replace(/Notification$/, '')
            .replace(/([a-z])([A-Z])/g, '$1 $2')
            .replace(/[_-]+/g, ' ')
            .trim()
            .replace(/^\w/, (c) => c.toUpperCase()) || 'Notificación'
    );
}

/** Cuerpo legible: `data.message` o `data.body`, si existen. */
function notificationBody(n: NotificationItem): string | null {
    return readString(n.data, 'message') ?? readString(n.data, 'body');
}

function fmtDateTime(value: string | null): string {
    if (!value) {
        return '—';
    }

    try {
        return new Date(value).toLocaleString('es-ES', {
            dateStyle: 'medium',
            timeStyle: 'short',
        });
    } catch {
        return value;
    }
}

const RELATIVE = new Intl.RelativeTimeFormat('es-ES', { numeric: 'auto' });

const DIVISIONS: { amount: number; unit: Intl.RelativeTimeFormatUnit }[] = [
    { amount: 60, unit: 'second' },
    { amount: 60, unit: 'minute' },
    { amount: 24, unit: 'hour' },
    { amount: 7, unit: 'day' },
    { amount: 4.34524, unit: 'week' },
    { amount: 12, unit: 'month' },
    { amount: Number.POSITIVE_INFINITY, unit: 'year' },
];

/** Fecha relativa en español ("hace 3 horas"); null si no hay fecha. */
function fmtRelative(value: string | null): string | null {
    if (!value) {
        return null;
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return null;
    }

    let duration = (date.getTime() - Date.now()) / 1000;

    for (const division of DIVISIONS) {
        if (Math.abs(duration) < division.amount) {
            return RELATIVE.format(Math.round(duration), division.unit);
        }

        duration /= division.amount;
    }

    return null;
}

export default function NotificationsIndex({ notifications }: Props) {
    // Id en curso de marcado, para deshabilitar su botón sin bloquear el resto.
    const [markingId, setMarkingId] = useState<string | null>(null);

    const unreadCount = notifications.filter((n) => n.read_at === null).length;

    const markAsRead = (id: string) => {
        setMarkingId(id);
        router.post(
            markRead.url(id),
            {},
            {
                preserveScroll: true,
                onFinish: () => setMarkingId(null),
            },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Notificaciones" />
            <div className="flex flex-col gap-6 p-3 lg:p-6">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <Heading
                        title="Notificaciones"
                        description="Avisos de plazos, recordatorios y actividad de tus expedientes."
                    />
                    {unreadCount > 0 && (
                        <Badge
                            variant="outline"
                            className="border-primary/40 bg-primary/10 text-primary"
                        >
                            {unreadCount} sin leer
                        </Badge>
                    )}
                </div>

                <Reveal as="div" delay={40}>
                    {notifications.length === 0 ? (
                        <div className="rounded-md border border-dashed bg-card p-12 text-center">
                            <BellOff
                                className="mx-auto mb-3 size-10 opacity-50"
                                aria-hidden
                            />
                            <h2 className="text-lg font-semibold">
                                No tienes notificaciones
                            </h2>
                            <p className="mt-2 text-sm text-muted-foreground">
                                Aquí aparecerán los avisos de plazos,
                                recordatorios y actividad de tus expedientes.
                            </p>
                        </div>
                    ) : (
                        <ul className="flex flex-col gap-2">
                            {notifications.map((n) => {
                                const isUnread = n.read_at === null;
                                const title = notificationTitle(n);
                                const body = notificationBody(n);
                                const relative = fmtRelative(n.created_at);

                                return (
                                    <li key={n.id}>
                                        <article
                                            aria-label={
                                                isUnread
                                                    ? `Notificación sin leer: ${title}`
                                                    : `Notificación: ${title}`
                                            }
                                            className={cn(
                                                'flex flex-wrap items-start gap-3 rounded-md border bg-card p-4 transition-colors',
                                                isUnread &&
                                                    'border-primary/40 bg-primary/5',
                                            )}
                                        >
                                            <div
                                                className={cn(
                                                    'mt-0.5 shrink-0 rounded-full p-2',
                                                    isUnread
                                                        ? 'bg-primary/10 text-primary'
                                                        : 'bg-muted text-muted-foreground',
                                                )}
                                            >
                                                <Bell
                                                    className="size-4"
                                                    aria-hidden
                                                />
                                            </div>

                                            <div className="min-w-0 flex-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <h3
                                                        className={cn(
                                                            'text-sm',
                                                            isUnread
                                                                ? 'font-semibold text-foreground'
                                                                : 'font-medium text-foreground',
                                                        )}
                                                    >
                                                        {title}
                                                    </h3>
                                                    {isUnread && (
                                                        <span
                                                            className="inline-block size-2 rounded-full bg-primary"
                                                            aria-label="Sin leer"
                                                        />
                                                    )}
                                                </div>

                                                {body && (
                                                    <p className="mt-1 text-sm text-muted-foreground">
                                                        {body}
                                                    </p>
                                                )}

                                                <p
                                                    className="mt-1 text-xs text-muted-foreground"
                                                    title={fmtDateTime(
                                                        n.created_at,
                                                    )}
                                                >
                                                    {relative ??
                                                        fmtDateTime(
                                                            n.created_at,
                                                        )}
                                                </p>
                                            </div>

                                            {isUnread && (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    className="shrink-0"
                                                    onClick={() =>
                                                        markAsRead(n.id)
                                                    }
                                                    disabled={
                                                        markingId === n.id
                                                    }
                                                    aria-label={`Marcar como leída: ${title}`}
                                                >
                                                    <Check
                                                        className="mr-2 size-4"
                                                        aria-hidden
                                                    />
                                                    Marcar como leída
                                                </Button>
                                            )}
                                        </article>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </Reveal>
            </div>
        </AppLayout>
    );
}
