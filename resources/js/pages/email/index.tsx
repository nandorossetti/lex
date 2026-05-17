import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Inbox,
    Mail,
    MailOpen,
    Paperclip,
    RefreshCw,
    Search as SearchIcon,
    Settings as SettingsIcon,
    Trash2,
    X,
} from 'lucide-react';
import { useMemo, useState } from 'react';

import { ConfirmDialog } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import { Reveal } from '@/components/reveal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type CaseRef = { id: number; number: string; title: string | null };
type AccountRef = { id: number; label: string; email: string };

type EmailRow = {
    id: number;
    subject: string | null;
    from_email: string | null;
    from_name: string | null;
    received_at: string | null;
    has_attachments: boolean;
    attachments_count: number;
    is_unread: boolean;
    status: string;
    case: CaseRef | null;
    account: AccountRef;
};

type Option = { value: string; label: string };

type Props = {
    filters: {
        account_id: number | null;
        status: string;
        q: string;
    };
    options: { statuses: Option[]; accounts: AccountRef[] };
    messages: {
        data: EmailRow[];
        meta: {
            current_page: number;
            last_page: number;
            per_page: number;
            total: number;
        };
    };
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Email', href: '/email' }];

const ALL = '__all__';

const STATUS_TONE: Record<string, string> = {
    pendiente: 'border-warning/40 bg-warning/10 text-warning',
    vinculado: 'border-success/40 bg-success/10 text-success',
    ignorado: 'border-border/60 bg-muted text-muted-foreground',
};

function fmtDateTime(value: string | null): string {
    if (!value) {
return '—';
}

    try {
        return new Date(value).toLocaleString('es-ES', {
            dateStyle: 'short',
            timeStyle: 'short',
        });
    } catch {
        return value;
    }
}

export default function EmailIndex({ filters, options, messages }: Props) {
    const [accountId, setAccountId] = useState<string>(
        filters.account_id ? String(filters.account_id) : '',
    );
    const [status, setStatus] = useState(filters.status);
    const [query, setQuery] = useState(filters.q);

    const apply = (next: Partial<typeof filters>) => {
        router.get(
            '/email',
            {
                account_id: next.account_id ?? filters.account_id ?? undefined,
                status: (next.status ?? status) || undefined,
                q: (next.q ?? query) || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const reset = () => {
        setAccountId('');
        setStatus('');
        setQuery('');
        router.get(
            '/email',
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const hasFilters =
        Boolean(filters.account_id) ||
        Boolean(filters.status) ||
        Boolean(filters.q);

    const syncForm = useForm({});
    // Qué cuenta concreta se está sincronizando ahora — para animar
    // su botón en particular y dejar los demás interactivos.
    const [syncingId, setSyncingId] = useState<number | null>(null);

    const sync = (id: number) => {
        setSyncingId(id);
        syncForm.post(`/email/cuentas/${id}/sincronizar`, {
            preserveScroll: true,
            onFinish: () => setSyncingId(null),
        });
    };

    // Selección masiva.
    const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set());
    const [confirmDeleteOpen, setConfirmDeleteOpen] = useState(false);
    const bulkForm = useForm<{
        action: 'mark_read' | 'mark_unread' | 'delete';
        ids: number[];
    }>({ action: 'mark_read', ids: [] });

    const visibleIds = useMemo(
        () => messages.data.map((m) => m.id),
        [messages.data],
    );
    const allVisibleSelected =
        visibleIds.length > 0 && visibleIds.every((id) => selectedIds.has(id));
    const someVisibleSelected =
        !allVisibleSelected && visibleIds.some((id) => selectedIds.has(id));

    const toggleAllVisible = (checked: boolean) => {
        setSelectedIds((prev) => {
            const next = new Set(prev);

            if (checked) {
                visibleIds.forEach((id) => next.add(id));
            } else {
                visibleIds.forEach((id) => next.delete(id));
            }

            return next;
        });
    };

    const toggleOne = (id: number, checked: boolean) => {
        setSelectedIds((prev) => {
            const next = new Set(prev);

            if (checked) {
                next.add(id);
            } else {
                next.delete(id);
            }

            return next;
        });
    };

    const runBulk = (action: 'mark_read' | 'mark_unread' | 'delete') => {
        const ids = Array.from(selectedIds);

        if (ids.length === 0) {
            return;
        }

        bulkForm.transform(() => ({ action, ids }));
        bulkForm.post('/email/acciones', {
            preserveScroll: true,
            onSuccess: () => {
                setSelectedIds(new Set());
                setConfirmDeleteOpen(false);
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Email" />
            <div className="flex flex-col gap-6 p-3 lg:p-6">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <Heading
                        title="Bandeja de email"
                        description="Sincroniza tus cuentas IMAP y vincula cada email a un expediente como comunicación."
                    />
                    <Button asChild variant="outline">
                        <Link href="/configuracion/email/cuentas">
                            <SettingsIcon
                                className="mr-2 size-4"
                                aria-hidden
                            />
                            Cuentas
                        </Link>
                    </Button>
                </div>

                {options.accounts.length === 0 ? (
                    <Reveal as="div" delay={40}>
                        <div className="rounded-md border border-dashed bg-card p-12 text-center">
                            <Mail
                                className="mx-auto mb-3 size-10 opacity-50"
                                aria-hidden
                            />
                            <h2 className="text-lg font-semibold">
                                Aún no has conectado ninguna cuenta
                            </h2>
                            <p className="mt-2 text-sm text-muted-foreground">
                                Configura tu primer buzón IMAP (Gmail con app
                                password, Outlook IMAP, hosting estándar)
                                para poder sincronizar y vincular emails.
                            </p>
                            <Button asChild className="mt-4">
                                <Link href="/configuracion/email/cuentas">
                                    Añadir cuenta
                                </Link>
                            </Button>
                        </div>
                    </Reveal>
                ) : (
                    <>
                        {/* Botones de sync por cuenta */}
                        <Reveal
                            as="div"
                            delay={20}
                            className="flex flex-wrap gap-2 rounded-md border bg-card p-3"
                        >
                            {options.accounts.map((a) => {
                                const isSyncing = syncingId === a.id;

                                return (
                                    <Button
                                        key={a.id}
                                        variant="outline"
                                        size="sm"
                                        onClick={() => sync(a.id)}
                                        disabled={syncForm.processing}
                                        aria-busy={isSyncing}
                                    >
                                        <RefreshCw
                                            className={`mr-2 size-4 ${
                                                isSyncing ? 'animate-spin' : ''
                                            }`}
                                            aria-hidden
                                        />
                                        {isSyncing
                                            ? `Sincronizando ${a.label}…`
                                            : `Sincronizar ${a.label}`}
                                    </Button>
                                );
                            })}
                        </Reveal>

                        {/* Filtros */}
                        <Reveal
                            as="div"
                            delay={40}
                            className="flex flex-wrap items-end gap-3 rounded-md border bg-card p-3"
                        >
                            <div className="grid gap-1">
                                <Label
                                    htmlFor="filter-q"
                                    className="text-xs text-muted-foreground"
                                >
                                    Buscar
                                </Label>
                                <div className="relative">
                                    <SearchIcon
                                        className="absolute top-2.5 left-2.5 size-4 text-muted-foreground"
                                        aria-hidden
                                    />
                                    <Input
                                        id="filter-q"
                                        value={query}
                                        onChange={(e) =>
                                            setQuery(e.target.value)
                                        }
                                        onKeyDown={(e) => {
                                            if (e.key === 'Enter') {
apply({ q: query });
}
                                        }}
                                        placeholder="Asunto, remitente…"
                                        className="w-72 pl-8"
                                    />
                                </div>
                            </div>

                            <div className="grid gap-1">
                                <Label
                                    htmlFor="filter-account"
                                    className="text-xs text-muted-foreground"
                                >
                                    Cuenta
                                </Label>
                                <Select
                                    value={accountId === '' ? ALL : accountId}
                                    onValueChange={(v) => {
                                        const next = v === ALL ? '' : v;
                                        setAccountId(next);
                                        apply({
                                            account_id:
                                                next === ''
                                                    ? null
                                                    : Number.parseInt(
                                                          next,
                                                          10,
                                                      ),
                                        });
                                    }}
                                >
                                    <SelectTrigger
                                        id="filter-account"
                                        className="w-56"
                                    >
                                        <SelectValue placeholder="Todas" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={ALL}>
                                            Todas
                                        </SelectItem>
                                        {options.accounts.map((a) => (
                                            <SelectItem
                                                key={a.id}
                                                value={String(a.id)}
                                            >
                                                {a.label} ({a.email})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="grid gap-1">
                                <Label
                                    htmlFor="filter-status"
                                    className="text-xs text-muted-foreground"
                                >
                                    Estado
                                </Label>
                                <Select
                                    value={status === '' ? ALL : status}
                                    onValueChange={(v) => {
                                        const next = v === ALL ? '' : v;
                                        setStatus(next);
                                        apply({ status: next });
                                    }}
                                >
                                    <SelectTrigger
                                        id="filter-status"
                                        className="w-44"
                                    >
                                        <SelectValue placeholder="Todos" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={ALL}>
                                            Todos
                                        </SelectItem>
                                        {options.statuses.map((s) => (
                                            <SelectItem
                                                key={s.value}
                                                value={s.value}
                                            >
                                                {s.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => apply({ q: query })}
                            >
                                Aplicar
                            </Button>
                            {hasFilters && (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={reset}
                                >
                                    <X className="mr-1 size-4" aria-hidden />
                                    Limpiar
                                </Button>
                            )}
                        </Reveal>

                        {/* Barra de acciones masivas */}
                        {selectedIds.size > 0 && (
                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-primary/40 bg-primary/5 p-3 text-sm">
                                <span className="font-medium">
                                    {selectedIds.size}{' '}
                                    {selectedIds.size === 1
                                        ? 'email seleccionado'
                                        : 'emails seleccionados'}
                                </span>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => runBulk('mark_read')}
                                        disabled={bulkForm.processing}
                                    >
                                        <MailOpen
                                            className="mr-2 size-4"
                                            aria-hidden
                                        />
                                        Marcar como leído
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => runBulk('mark_unread')}
                                        disabled={bulkForm.processing}
                                    >
                                        <Mail
                                            className="mr-2 size-4"
                                            aria-hidden
                                        />
                                        Marcar como no leído
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="destructive"
                                        onClick={() =>
                                            setConfirmDeleteOpen(true)
                                        }
                                        disabled={bulkForm.processing}
                                    >
                                        <Trash2
                                            className="mr-2 size-4"
                                            aria-hidden
                                        />
                                        Eliminar
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={() =>
                                            setSelectedIds(new Set())
                                        }
                                    >
                                        Cancelar
                                    </Button>
                                </div>
                            </div>
                        )}

                        {/* Bandeja */}
                        <Reveal as="div" delay={80}>
                            <div className="rounded-md border bg-card">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead className="w-8">
                                                <Checkbox
                                                    aria-label="Seleccionar todo"
                                                    checked={
                                                        allVisibleSelected ||
                                                        (someVisibleSelected &&
                                                            'indeterminate')
                                                    }
                                                    onCheckedChange={(v) =>
                                                        toggleAllVisible(
                                                            v === true,
                                                        )
                                                    }
                                                />
                                            </TableHead>
                                            <TableHead>Recibido</TableHead>
                                            <TableHead>De</TableHead>
                                            <TableHead>Asunto</TableHead>
                                            <TableHead>Cuenta</TableHead>
                                            <TableHead>Estado</TableHead>
                                            <TableHead>Expediente</TableHead>
                                            <TableHead className="text-right">
                                                Adj.
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {messages.data.length === 0 && (
                                            <TableRow>
                                                <TableCell
                                                    colSpan={8}
                                                    className="py-12 text-center text-sm text-muted-foreground"
                                                >
                                                    <Inbox
                                                        className="mx-auto mb-3 size-8 opacity-50"
                                                        aria-hidden
                                                    />
                                                    <p>
                                                        No hay emails para los
                                                        filtros actuales.
                                                    </p>
                                                </TableCell>
                                            </TableRow>
                                        )}
                                        {messages.data.map((m) => (
                                            <TableRow
                                                key={m.id}
                                                data-state={
                                                    selectedIds.has(m.id)
                                                        ? 'selected'
                                                        : undefined
                                                }
                                                onClick={() =>
                                                    router.visit(
                                                        `/email/${m.id}`,
                                                    )
                                                }
                                                className={`cursor-pointer ${
                                                    m.is_unread
                                                        ? 'font-semibold'
                                                        : ''
                                                }`}
                                            >
                                                <TableCell
                                                    className="w-8"
                                                    onClick={(e) =>
                                                        e.stopPropagation()
                                                    }
                                                >
                                                    <Checkbox
                                                        aria-label={`Seleccionar ${m.subject ?? m.id}`}
                                                        checked={selectedIds.has(
                                                            m.id,
                                                        )}
                                                        onCheckedChange={(v) =>
                                                            toggleOne(
                                                                m.id,
                                                                v === true,
                                                            )
                                                        }
                                                    />
                                                </TableCell>
                                                <TableCell className="whitespace-nowrap text-sm">
                                                    {m.is_unread && (
                                                        <span
                                                            className="mr-2 inline-block size-2 rounded-full bg-primary align-middle"
                                                            aria-label="Sin leer"
                                                        />
                                                    )}
                                                    <span
                                                        className={
                                                            m.is_unread
                                                                ? 'text-foreground'
                                                                : 'text-muted-foreground'
                                                        }
                                                    >
                                                        {fmtDateTime(
                                                            m.received_at,
                                                        )}
                                                    </span>
                                                </TableCell>
                                                <TableCell className="max-w-[24ch] truncate">
                                                    <span
                                                        className={
                                                            m.is_unread
                                                                ? 'font-semibold'
                                                                : 'font-medium'
                                                        }
                                                    >
                                                        {m.from_name ??
                                                            m.from_email ??
                                                            '—'}
                                                    </span>
                                                    <span className="block text-xs font-normal text-muted-foreground">
                                                        {m.from_email}
                                                    </span>
                                                </TableCell>
                                                <TableCell className="max-w-[40ch] truncate">
                                                    {m.has_attachments && (
                                                        <Paperclip
                                                            className="mr-1.5 inline size-3.5 text-muted-foreground align-[-2px]"
                                                            aria-label="Tiene adjuntos"
                                                        />
                                                    )}
                                                    {m.subject ??
                                                        '(sin asunto)'}
                                                </TableCell>
                                                <TableCell className="text-sm text-muted-foreground">
                                                    {m.account.label}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge
                                                        variant="outline"
                                                        className={
                                                            STATUS_TONE[
                                                                m.status
                                                            ] ?? ''
                                                        }
                                                    >
                                                        {m.status.replaceAll(
                                                            '_',
                                                            ' ',
                                                        )}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell
                                                    className="font-mono text-sm"
                                                    onClick={(e) =>
                                                        e.stopPropagation()
                                                    }
                                                >
                                                    {m.case ? (
                                                        <Link
                                                            href={`/expedientes/${m.case.id}`}
                                                            className="hover:underline"
                                                        >
                                                            {m.case.number}
                                                        </Link>
                                                    ) : (
                                                        '—'
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-right tabular-nums">
                                                    {m.has_attachments ? (
                                                        <span className="inline-flex items-center gap-1 text-muted-foreground">
                                                            <Paperclip
                                                                className="size-3.5"
                                                                aria-hidden
                                                            />
                                                            {
                                                                m.attachments_count
                                                            }
                                                        </span>
                                                    ) : (
                                                        '—'
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>

                            {messages.meta.last_page > 1 && (
                                <div className="mt-3 flex items-center justify-between text-sm text-muted-foreground">
                                    <span>
                                        Página {messages.meta.current_page} de{' '}
                                        {messages.meta.last_page} —{' '}
                                        {messages.meta.total} emails
                                    </span>
                                    <div className="flex gap-2">
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            disabled={
                                                messages.meta.current_page <= 1
                                            }
                                            onClick={() =>
                                                router.get(
                                                    '/email',
                                                    {
                                                        ...filters,
                                                        page:
                                                            messages.meta
                                                                .current_page -
                                                            1,
                                                    },
                                                    {
                                                        preserveState: true,
                                                        preserveScroll: true,
                                                        replace: true,
                                                    },
                                                )
                                            }
                                        >
                                            Anterior
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            disabled={
                                                messages.meta.current_page >=
                                                messages.meta.last_page
                                            }
                                            onClick={() =>
                                                router.get(
                                                    '/email',
                                                    {
                                                        ...filters,
                                                        page:
                                                            messages.meta
                                                                .current_page +
                                                            1,
                                                    },
                                                    {
                                                        preserveState: true,
                                                        preserveScroll: true,
                                                        replace: true,
                                                    },
                                                )
                                            }
                                        >
                                            Siguiente
                                        </Button>
                                    </div>
                                </div>
                            )}
                        </Reveal>
                    </>
                )}
            </div>

            <ConfirmDialog
                open={confirmDeleteOpen}
                onOpenChange={setConfirmDeleteOpen}
                title="Eliminar emails seleccionados"
                description={
                    <>
                        Vas a eliminar{' '}
                        <strong>{selectedIds.size}</strong>{' '}
                        {selectedIds.size === 1
                            ? 'email'
                            : 'emails'}{' '}
                        del servidor IMAP. Esta acción se replica en remoto
                        y no se puede deshacer desde aquí.
                    </>
                }
                confirmLabel="Eliminar"
                variant="destructive"
                onConfirm={() => runBulk('delete')}
            />
        </AppLayout>
    );
}
