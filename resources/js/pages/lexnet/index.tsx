import { Head, Link, router, useForm } from '@inertiajs/react';
import { Inbox, Search as SearchIcon, Upload, X } from 'lucide-react';
import { useState } from 'react';

import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Reveal } from '@/components/reveal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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

type Notification = {
    id: number;
    external_id: string;
    message_class: string;
    status: string;
    subject: string | null;
    court_name: string | null;
    procedure_number: string | null;
    nig: string | null;
    issued_at: string | null;
    received_at: string | null;
    files_count: number;
    case: CaseRef | null;
};

type Option = { value: string; label: string };

type Props = {
    filters: { status: string; message_class: string; q: string };
    options: { statuses: Option[]; message_classes: Option[] };
    notifications: {
        data: Notification[];
        meta: {
            current_page: number;
            last_page: number;
            per_page: number;
            total: number;
        };
    };
    permissions: {
        canUpload: boolean;
        canAcknowledge: boolean;
        canLink: boolean;
        canDelete: boolean;
    };
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'LexNET', href: '/lexnet' },
];

const ALL = '__all__';

const STATUS_TONE: Record<string, 'pending' | 'ack' | 'linked' | 'archived'> = {
    pendiente: 'pending',
    acuse_recibido: 'ack',
    vinculada: 'linked',
    archivada: 'archived',
};

function fmtDate(value: string | null): string {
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

function StatusBadge({ status, label }: { status: string; label: string }) {
    const tone = STATUS_TONE[status];
    const className =
        tone === 'pending'
            ? 'border-warning/40 bg-warning/10 text-warning'
            : tone === 'ack'
              ? 'border-info/40 bg-info/10 text-info'
              : tone === 'linked'
                ? 'border-success/40 bg-success/10 text-success'
                : 'border-border/60 bg-muted text-muted-foreground';

    return (
        <Badge variant="outline" className={className}>
            {label}
        </Badge>
    );
}

export default function LexnetIndex({
    filters,
    options,
    notifications,
    permissions,
}: Props) {
    const [status, setStatus] = useState(filters.status);
    const [messageClass, setMessageClass] = useState(filters.message_class);
    const [query, setQuery] = useState(filters.q);

    const apply = (next: {
        status?: string;
        message_class?: string;
        q?: string;
    }) => {
        router.get(
            '/lexnet',
            {
                status: next.status || undefined,
                message_class: next.message_class || undefined,
                q: next.q || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const reset = () => {
        setStatus('');
        setMessageClass('');
        setQuery('');
        router.get(
            '/lexnet',
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const hasFilters =
        Boolean(filters.status) ||
        Boolean(filters.message_class) ||
        Boolean(filters.q);

    const [uploadOpen, setUploadOpen] = useState(false);
    const uploadForm = useForm<{ package: File | null }>({ package: null });

    const submitUpload = (e: React.FormEvent) => {
        e.preventDefault();
        uploadForm.post('/lexnet', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setUploadOpen(false);
                uploadForm.reset('package');
            },
        });
    };

    const closeUpload = (open: boolean) => {
        setUploadOpen(open);

        if (!open) {
            uploadForm.reset('package');
            uploadForm.clearErrors();
        }
    };

    const statusLabel = (value: string): string =>
        options.statuses.find((s) => s.value === value)?.label ?? value;
    const classLabel = (value: string): string =>
        options.message_classes.find((c) => c.value === value)?.label ?? value;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="LexNET" />
            <div className="flex flex-col gap-6 p-3 lg:p-6">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <Heading
                        title="Bandeja LexNET"
                        description="Importa el paquete ZIP descargado del portal LexNET y vincúlalo al expediente."
                    />
                    {permissions.canUpload && (
                        <Button onClick={() => setUploadOpen(true)}>
                            <Upload className="mr-2 size-4" aria-hidden />
                            Importar paquete LexNET
                        </Button>
                    )}
                </div>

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
                                onChange={(e) => setQuery(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') {
                                        apply({
                                            status,
                                            message_class: messageClass,
                                            q: query,
                                        });
                                    }
                                }}
                                placeholder="Asunto, juzgado, autos, NIG…"
                                className="w-72 pl-8"
                            />
                        </div>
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
                                apply({
                                    status: next,
                                    message_class: messageClass,
                                    q: query,
                                });
                            }}
                        >
                            <SelectTrigger id="filter-status" className="w-44">
                                <SelectValue placeholder="Todos" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>Todos</SelectItem>
                                {options.statuses.map((s) => (
                                    <SelectItem key={s.value} value={s.value}>
                                        {s.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="grid gap-1">
                        <Label
                            htmlFor="filter-class"
                            className="text-xs text-muted-foreground"
                        >
                            Clase
                        </Label>
                        <Select
                            value={messageClass === '' ? ALL : messageClass}
                            onValueChange={(v) => {
                                const next = v === ALL ? '' : v;
                                setMessageClass(next);
                                apply({
                                    status,
                                    message_class: next,
                                    q: query,
                                });
                            }}
                        >
                            <SelectTrigger id="filter-class" className="w-44">
                                <SelectValue placeholder="Todas" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>Todas</SelectItem>
                                {options.message_classes.map((c) => (
                                    <SelectItem key={c.value} value={c.value}>
                                        {c.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>

                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() =>
                            apply({
                                status,
                                message_class: messageClass,
                                q: query,
                            })
                        }
                    >
                        Aplicar
                    </Button>

                    {hasFilters && (
                        <Button size="sm" variant="ghost" onClick={reset}>
                            <X className="mr-1 size-4" aria-hidden />
                            Limpiar
                        </Button>
                    )}
                </Reveal>

                {/* Tabla */}
                <Reveal as="div" delay={80}>
                    <div className="rounded-md border bg-card">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Recibida</TableHead>
                                    <TableHead>Clase</TableHead>
                                    <TableHead>Asunto</TableHead>
                                    <TableHead>Juzgado</TableHead>
                                    <TableHead>Autos</TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead>Expediente</TableHead>
                                    <TableHead className="text-right">
                                        Archivos
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {notifications.data.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={8}
                                            className="py-12 text-center text-sm text-muted-foreground"
                                        >
                                            <Inbox
                                                className="mx-auto mb-3 size-8 opacity-50"
                                                aria-hidden
                                            />
                                            <p className="font-medium">
                                                Bandeja vacía
                                            </p>
                                            <p>
                                                Importa el primer paquete LexNET
                                                desde el botón superior.
                                            </p>
                                        </TableCell>
                                    </TableRow>
                                )}
                                {notifications.data.map((n) => (
                                    <TableRow key={n.id}>
                                        <TableCell className="whitespace-nowrap">
                                            {fmtDate(n.received_at)}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="outline">
                                                {classLabel(n.message_class)}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="max-w-[28ch] truncate">
                                            <Link
                                                href={`/lexnet/${n.id}`}
                                                className="hover:underline"
                                            >
                                                {n.subject ??
                                                    `(${n.external_id})`}
                                            </Link>
                                        </TableCell>
                                        <TableCell className="max-w-[24ch] truncate text-sm text-muted-foreground">
                                            {n.court_name ?? '—'}
                                        </TableCell>
                                        <TableCell className="font-mono text-sm text-muted-foreground">
                                            {n.procedure_number ?? '—'}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                status={n.status}
                                                label={statusLabel(n.status)}
                                            />
                                        </TableCell>
                                        <TableCell className="font-mono text-sm">
                                            {n.case ? (
                                                <Link
                                                    href={`/expedientes/${n.case.id}`}
                                                    className="hover:underline"
                                                >
                                                    {n.case.number}
                                                </Link>
                                            ) : (
                                                '—'
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {n.files_count}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>

                    {notifications.meta.last_page > 1 && (
                        <div className="mt-3 flex items-center justify-between text-sm text-muted-foreground">
                            <span>
                                Página {notifications.meta.current_page} de{' '}
                                {notifications.meta.last_page} —{' '}
                                {notifications.meta.total} notificaciones
                            </span>
                            <div className="flex gap-2">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    disabled={
                                        notifications.meta.current_page <= 1
                                    }
                                    onClick={() =>
                                        router.get(
                                            '/lexnet',
                                            {
                                                page:
                                                    notifications.meta
                                                        .current_page - 1,
                                                ...filters,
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
                                        notifications.meta.current_page >=
                                        notifications.meta.last_page
                                    }
                                    onClick={() =>
                                        router.get(
                                            '/lexnet',
                                            {
                                                page:
                                                    notifications.meta
                                                        .current_page + 1,
                                                ...filters,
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
            </div>

            <Dialog open={uploadOpen} onOpenChange={closeUpload}>
                <DialogContent>
                    <form onSubmit={submitUpload} className="grid gap-4">
                        <DialogHeader>
                            <DialogTitle>Importar paquete LexNET</DialogTitle>
                            <DialogDescription>
                                Sube el ZIP que descargaste desde el portal
                                LexNET. Lex extraerá el descriptor, el escrito
                                y los anexos, los clasificará y los dejará
                                listos para vincular al expediente.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="grid gap-2">
                            <Label htmlFor="package" required>
                                Paquete ZIP
                            </Label>
                            <Input
                                id="package"
                                type="file"
                                accept=".zip,application/zip"
                                onChange={(e) =>
                                    uploadForm.setData(
                                        'package',
                                        e.target.files?.[0] ?? null,
                                    )
                                }
                            />
                            <InputError message={uploadForm.errors.package} />
                            <p className="text-xs text-muted-foreground">
                                Tamaño máximo: 40 MB. Se aceptan ZIPs
                                generados por LexNET Justicia o LexNET
                                Abogacía.
                            </p>
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => closeUpload(false)}
                                disabled={uploadForm.processing}
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    uploadForm.processing ||
                                    !uploadForm.data.package
                                }
                            >
                                Importar
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
