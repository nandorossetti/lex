import { Head, Link, useForm } from '@inertiajs/react';
import {
    Archive,
    CheckCircle2,
    Download,
    FileText,
    Link as LinkIcon,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';

import { ConfirmDialog } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Reveal } from '@/components/reveal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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

type LexnetFile = {
    id: number;
    kind: string;
    original_filename: string;
    mime_type: string;
    size_bytes: number;
    document_id: number | null;
};

type Notification = {
    id: number;
    external_id: string;
    message_class: string;
    message_class_label: string | null;
    status: string;
    subject: string | null;
    court_name: string | null;
    court_city: string | null;
    procedure_number: string | null;
    procedure_type: string | null;
    nig: string | null;
    jurisdiction: string | null;
    issued_at: string | null;
    received_at: string | null;
    acknowledged_at: string | null;
    source_zip_filename: string | null;
    case: CaseRef | null;
    uploader: { id: number; name: string } | null;
    acknowledger: { id: number; name: string } | null;
    linker: { id: number; name: string } | null;
    files: LexnetFile[];
};

type Props = {
    notification: Notification;
    assignable_cases: CaseRef[];
    permissions: {
        canAcknowledge: boolean;
        canLink: boolean;
        canDelete: boolean;
    };
};

const KIND_LABEL: Record<string, string> = {
    descriptor: 'Descriptor',
    acuse: 'Acuse',
    escrito: 'Escrito principal',
    anexo: 'Anexo',
    firma: 'Firma',
    otro: 'Otro',
};

function fmtDate(value: string | null): string {
    if (!value) {
return '—';
}

    try {
        return new Date(value).toLocaleString('es-ES');
    } catch {
        return value;
    }
}

function fmtSize(bytes: number): string {
    if (bytes < 1024) {
return `${bytes} B`;
}

    if (bytes < 1024 * 1024) {
return `${(bytes / 1024).toFixed(1)} kB`;
}

    return `${(bytes / 1024 / 1024).toFixed(2)} MB`;
}

export default function LexnetShow({
    notification: n,
    assignable_cases,
    permissions,
}: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'LexNET', href: '/lexnet' },
        { title: n.external_id, href: `/lexnet/${n.id}` },
    ];

    const acknowledgeForm = useForm({});
    const archiveForm = useForm({});
    const deleteForm = useForm({});

    const [deleteOpen, setDeleteOpen] = useState(false);
    const [linkOpen, setLinkOpen] = useState(false);

    const linkForm = useForm<{ case_id: string; promote_files: boolean }>({
        case_id: '',
        promote_files: true,
    });

    const submitLink = (e: React.FormEvent) => {
        e.preventDefault();
        linkForm.transform((data) => ({
            case_id: Number.parseInt(data.case_id, 10) || 0,
            promote_files: data.promote_files,
        }));
        linkForm.post(`/lexnet/${n.id}/vincular`, {
            preserveScroll: true,
            onSuccess: () => {
                setLinkOpen(false);
                linkForm.reset();
            },
        });
    };

    const closeLink = (open: boolean) => {
        setLinkOpen(open);

        if (!open) {
            linkForm.reset();
            linkForm.clearErrors();
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={n.subject ?? n.external_id} />
            <div className="flex flex-col gap-6 p-3 lg:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="space-y-1">
                        <p className="text-xs font-medium tracking-[0.18em] text-muted-foreground uppercase">
                            {n.message_class_label ?? n.message_class} ·{' '}
                            <span className="font-mono">{n.external_id}</span>
                        </p>
                        <Heading
                            title={n.subject ?? '(sin asunto)'}
                            description={
                                n.court_name
                                    ? `${n.court_name}${n.procedure_number ? ` · Autos ${n.procedure_number}` : ''}`
                                    : undefined
                            }
                        />
                    </div>

                    <div className="flex flex-wrap gap-2">
                        {permissions.canAcknowledge &&
                            n.status === 'pendiente' && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        acknowledgeForm.post(
                                            `/lexnet/${n.id}/acuse`,
                                            { preserveScroll: true },
                                        )
                                    }
                                    disabled={acknowledgeForm.processing}
                                >
                                    <CheckCircle2
                                        className="mr-2 size-4"
                                        aria-hidden
                                    />
                                    Marcar acuse
                                </Button>
                            )}
                        {permissions.canLink && (
                            <Button
                                size="sm"
                                onClick={() => setLinkOpen(true)}
                                disabled={n.status === 'archivada'}
                            >
                                <LinkIcon
                                    className="mr-2 size-4"
                                    aria-hidden
                                />
                                {n.case ? 'Cambiar expediente' : 'Vincular a expediente'}
                            </Button>
                        )}
                        {permissions.canAcknowledge &&
                            n.status !== 'archivada' && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() =>
                                        archiveForm.post(
                                            `/lexnet/${n.id}/archivar`,
                                            { preserveScroll: true },
                                        )
                                    }
                                    disabled={archiveForm.processing}
                                >
                                    <Archive
                                        className="mr-2 size-4"
                                        aria-hidden
                                    />
                                    Archivar
                                </Button>
                            )}
                        {permissions.canDelete && (
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => setDeleteOpen(true)}
                                className="text-destructive hover:text-destructive"
                            >
                                <Trash2 className="mr-2 size-4" aria-hidden />
                                Eliminar
                            </Button>
                        )}
                    </div>
                </div>

                <Reveal
                    as="dl"
                    delay={40}
                    className="grid grid-cols-2 gap-x-8 gap-y-4 border-y border-border/60 py-6 text-sm md:grid-cols-3 lg:grid-cols-4"
                >
                    <Field label="Estado">
                        <Badge variant="outline">
                            {n.status.replaceAll('_', ' ')}
                        </Badge>
                    </Field>
                    <Field label="Recibida">{fmtDate(n.received_at)}</Field>
                    <Field label="Emitida">{fmtDate(n.issued_at)}</Field>
                    <Field label="Acusada">
                        {n.acknowledged_at
                            ? `${fmtDate(n.acknowledged_at)}${n.acknowledger ? ` · ${n.acknowledger.name}` : ''}`
                            : '—'}
                    </Field>
                    <Field label="NIG">{n.nig ?? '—'}</Field>
                    <Field label="Procedimiento">
                        {n.procedure_type ?? '—'}
                    </Field>
                    <Field label="Jurisdicción">
                        {n.jurisdiction ?? '—'}
                    </Field>
                    <Field label="Expediente">
                        {n.case ? (
                            <Link
                                href={`/expedientes/${n.case.id}`}
                                className="font-mono hover:underline"
                            >
                                {n.case.number}
                            </Link>
                        ) : (
                            '—'
                        )}
                    </Field>
                </Reveal>

                <Reveal as="section" delay={80}>
                    <header className="mb-3 flex items-baseline justify-between border-b border-border/60 pb-2">
                        <h2 className="text-base font-semibold tracking-tight">
                            Archivos del paquete
                        </h2>
                        <span className="text-xs text-muted-foreground">
                            {n.files.length}{' '}
                            {n.files.length === 1 ? 'archivo' : 'archivos'} ·
                            ZIP origen{' '}
                            <span className="font-mono">
                                {n.source_zip_filename ?? '—'}
                            </span>
                        </span>
                    </header>
                    <div className="rounded-md border bg-card">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Tipo</TableHead>
                                    <TableHead>Nombre</TableHead>
                                    <TableHead className="text-right">
                                        Tamaño
                                    </TableHead>
                                    <TableHead>Documento</TableHead>
                                    <TableHead className="text-right">
                                        Acciones
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {n.files.map((f) => (
                                    <TableRow key={f.id}>
                                        <TableCell>
                                            <Badge variant="outline">
                                                {KIND_LABEL[f.kind] ?? f.kind}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="max-w-[40ch] truncate font-mono text-sm">
                                            <FileText
                                                className="mr-1 inline size-3.5 text-muted-foreground"
                                                aria-hidden
                                            />
                                            {f.original_filename}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums text-sm text-muted-foreground">
                                            {fmtSize(f.size_bytes)}
                                        </TableCell>
                                        <TableCell>
                                            {f.document_id ? (
                                                <Link
                                                    href={`/documentos/${f.document_id}`}
                                                    className="text-sm text-primary hover:underline"
                                                >
                                                    Ver en gestor
                                                </Link>
                                            ) : (
                                                <span className="text-xs text-muted-foreground">
                                                    —
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Button
                                                asChild
                                                variant="ghost"
                                                size="sm"
                                            >
                                                <a
                                                    href={`/lexnet/archivos/${f.id}/descargar`}
                                                >
                                                    <Download
                                                        className="mr-1 size-4"
                                                        aria-hidden
                                                    />
                                                    Descargar
                                                </a>
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                </Reveal>
            </div>

            {/* Vincular a expediente */}
            <Dialog open={linkOpen} onOpenChange={closeLink}>
                <DialogContent>
                    <form onSubmit={submitLink} className="grid gap-4">
                        <DialogHeader>
                            <DialogTitle>Vincular a expediente</DialogTitle>
                            <DialogDescription>
                                Vincula esta notificación a un expediente. Si
                                marcas la casilla, los escritos y anexos se
                                añadirán también al gestor documental del
                                expediente.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="grid gap-2">
                            <Label htmlFor="case-select" required>
                                Expediente
                            </Label>
                            <Select
                                value={linkForm.data.case_id}
                                onValueChange={(v) =>
                                    linkForm.setData('case_id', v)
                                }
                            >
                                <SelectTrigger id="case-select">
                                    <SelectValue placeholder="Selecciona expediente" />
                                </SelectTrigger>
                                <SelectContent>
                                    {assignable_cases.length === 0 && (
                                        <SelectItem value="empty" disabled>
                                            No tienes expedientes disponibles
                                        </SelectItem>
                                    )}
                                    {assignable_cases.map((c) => (
                                        <SelectItem
                                            key={c.id}
                                            value={String(c.id)}
                                        >
                                            {c.number} —{' '}
                                            {c.title ?? '(sin título)'}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={linkForm.errors.case_id} />
                        </div>

                        <div className="flex items-start gap-2">
                            <Checkbox
                                id="promote_files"
                                checked={linkForm.data.promote_files}
                                onCheckedChange={(v) =>
                                    linkForm.setData(
                                        'promote_files',
                                        Boolean(v),
                                    )
                                }
                            />
                            <Label
                                htmlFor="promote_files"
                                className="cursor-pointer leading-snug"
                            >
                                Promocionar escritos y anexos al gestor
                                documental del expediente
                                <span className="block text-xs font-normal text-muted-foreground">
                                    Crea un `Document` por cada archivo
                                    relevante. El binario no se duplica.
                                </span>
                            </Label>
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => closeLink(false)}
                                disabled={linkForm.processing}
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    linkForm.processing ||
                                    !linkForm.data.case_id
                                }
                            >
                                Vincular
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={deleteOpen}
                onOpenChange={setDeleteOpen}
                title="Eliminar notificación LexNET"
                description="Se eliminará el registro y los archivos del paquete que aún no se hayan promocionado al gestor documental. Esta acción queda registrada en auditoría."
                confirmLabel="Eliminar"
                variant="destructive"
                onConfirm={() =>
                    deleteForm.delete(`/lexnet/${n.id}`, {
                        preserveScroll: false,
                    })
                }
            />

            {/* Botón de submit "ghost" para que useForm processing dispare un re-render aunque no usemos ese form como visible. */}
            <span className="sr-only" aria-hidden>
                {acknowledgeForm.processing ? 'Procesando acuse' : ''}
                {archiveForm.processing ? 'Archivando' : ''}
                {deleteForm.processing ? 'Eliminando' : ''}
            </span>
        </AppLayout>
    );
}

function Field({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="flex flex-col gap-0.5">
            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {label}
            </dt>
            <dd className="text-sm">{children}</dd>
        </div>
    );
}
