import { Head, Link, useForm } from '@inertiajs/react';
import {
    Archive,
    Download,
    Eye,
    FileArchive,
    FileImage,
    FileSpreadsheet,
    FileText,
    FileType,
    File as FileIcon,
    Link as LinkIcon,
    Mail,
} from 'lucide-react';
import { useState } from 'react';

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
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type CaseRef = { id: number; number: string; title: string | null };
type AccountRef = { id: number; label: string; email: string };

type Attachment = {
    id: number;
    filename: string;
    mime_type: string;
    size_bytes: number;
    is_inline: boolean;
    storage_path: string | null;
    document_id: number | null;
};

type EmailMessage = {
    id: number;
    subject: string | null;
    from_email: string | null;
    from_name: string | null;
    to_addresses: { name: string | null; email: string }[] | null;
    cc_addresses: { name: string | null; email: string }[] | null;
    sent_at: string | null;
    received_at: string | null;
    body_preview: string | null;
    has_attachments: boolean;
    attachments_count: number;
    status: string;
    linked_at: string | null;
    case: CaseRef | null;
    communication: { id: number; case_id: number; subject: string | null } | null;
    account: AccountRef;
    attachments: Attachment[];
};

type MessageBody = {
    text: string | null;
    html: string | null;
    error: string | null;
};

type Props = {
    message: EmailMessage;
    body: MessageBody;
    assignable_cases: CaseRef[];
};

function fmtDateTime(value: string | null): string {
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

export default function EmailShow({
    message: m,
    body,
    assignable_cases,
}: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Email', href: '/email' },
        {
            title: m.subject ?? '(sin asunto)',
            href: `/email/${m.id}`,
        },
    ];

    const [linkOpen, setLinkOpen] = useState(false);

    const ignoreForm = useForm({});
    const linkForm = useForm<{
        case_id: string;
        promote_attachments: boolean;
    }>({
        case_id: '',
        promote_attachments: true,
    });

    const submitLink = (e: React.FormEvent) => {
        e.preventDefault();
        linkForm.transform((data) => ({
            case_id: Number.parseInt(data.case_id, 10) || 0,
            promote_attachments: data.promote_attachments,
        }));
        linkForm.post(`/email/${m.id}/vincular`, {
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
            <Head title={m.subject ?? 'Email'} />
            <div className="flex flex-col gap-6 p-3 lg:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="space-y-1">
                        <p className="text-xs font-medium tracking-[0.18em] text-muted-foreground uppercase">
                            {m.account.label} · {m.account.email}
                        </p>
                        <Heading
                            title={m.subject ?? '(sin asunto)'}
                            description={
                                m.from_name
                                    ? `${m.from_name} <${m.from_email}>`
                                    : m.from_email ?? undefined
                            }
                        />
                    </div>

                    <div className="flex flex-wrap gap-2">
                        {m.status !== 'vinculado' && (
                            <Button onClick={() => setLinkOpen(true)}>
                                <LinkIcon
                                    className="mr-2 size-4"
                                    aria-hidden
                                />
                                Vincular a expediente
                            </Button>
                        )}
                        {m.status === 'pendiente' && (
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() =>
                                    ignoreForm.post(
                                        `/email/${m.id}/ignorar`,
                                        { preserveScroll: true },
                                    )
                                }
                                disabled={ignoreForm.processing}
                            >
                                <Archive
                                    className="mr-2 size-4"
                                    aria-hidden
                                />
                                Ignorar
                            </Button>
                        )}
                        {m.communication && (
                            <Button asChild variant="outline" size="sm">
                                <Link
                                    href={`/expedientes/${m.communication.case_id}`}
                                >
                                    Ver expediente
                                </Link>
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
                            {m.status.replaceAll('_', ' ')}
                        </Badge>
                    </Field>
                    <Field label="Recibido">{fmtDateTime(m.received_at)}</Field>
                    <Field label="Enviado">{fmtDateTime(m.sent_at)}</Field>
                    <Field label="Vinculado">
                        {fmtDateTime(m.linked_at)}
                    </Field>
                    <Field label="Para">
                        {m.to_addresses && m.to_addresses.length > 0
                            ? m.to_addresses
                                  .map(
                                      (a) =>
                                          a.name
                                              ? `${a.name} <${a.email}>`
                                              : a.email,
                                  )
                                  .join(', ')
                            : '—'}
                    </Field>
                    {m.cc_addresses && m.cc_addresses.length > 0 && (
                        <Field label="CC">
                            {m.cc_addresses
                                .map(
                                    (a) =>
                                        a.name
                                            ? `${a.name} <${a.email}>`
                                            : a.email,
                                )
                                .join(', ')}
                        </Field>
                    )}
                    <Field label="Expediente">
                        {m.case ? (
                            <Link
                                href={`/expedientes/${m.case.id}`}
                                className="font-mono hover:underline"
                            >
                                {m.case.number}
                            </Link>
                        ) : (
                            '—'
                        )}
                    </Field>
                </Reveal>

                <Reveal as="section" delay={80}>
                    <header className="mb-3 flex items-baseline justify-between border-b border-border/60 pb-2">
                        <h2 className="text-base font-semibold tracking-tight">
                            Contenido
                        </h2>
                        <span className="text-xs text-muted-foreground">
                            {body.html
                                ? 'Renderizado HTML (sandbox)'
                                : body.text
                                  ? 'Texto plano'
                                  : 'Vista previa'}
                        </span>
                    </header>

                    {body.error && (
                        <p className="mb-3 rounded-md border border-warning/40 bg-warning/10 p-3 text-xs text-warning">
                            {body.error}
                        </p>
                    )}

                    <EmailBody body={body} preview={m.body_preview} />
                </Reveal>

                {m.attachments.length > 0 && (
                    <Reveal as="section" delay={120} className="space-y-3">
                        <header className="flex items-baseline justify-between border-b border-border/60 pb-2">
                            <h2 className="text-base font-semibold tracking-tight">
                                Adjuntos
                            </h2>
                            <span className="text-xs text-muted-foreground">
                                {m.attachments.length}{' '}
                                {m.attachments.length === 1
                                    ? 'archivo'
                                    : 'archivos'}
                            </span>
                        </header>

                        <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            {m.attachments
                                .filter((a) => !a.is_inline)
                                .map((a) => (
                                    <AttachmentChip
                                        key={a.id}
                                        attachment={a}
                                    />
                                ))}
                        </div>
                    </Reveal>
                )}
            </div>

            <Dialog open={linkOpen} onOpenChange={closeLink}>
                <DialogContent>
                    <form onSubmit={submitLink} className="grid gap-4">
                        <DialogHeader>
                            <DialogTitle>
                                Vincular email a expediente
                            </DialogTitle>
                            <DialogDescription>
                                Se creará una comunicación con el cuerpo del
                                email. Si marcas la casilla, los adjuntos
                                también se añadirán al gestor documental del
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
                                id="promote_attachments"
                                checked={linkForm.data.promote_attachments}
                                onCheckedChange={(v) =>
                                    linkForm.setData(
                                        'promote_attachments',
                                        Boolean(v),
                                    )
                                }
                            />
                            <Label
                                htmlFor="promote_attachments"
                                className="cursor-pointer leading-snug"
                            >
                                Promocionar adjuntos al gestor documental
                                <span className="block text-xs font-normal text-muted-foreground">
                                    Crea un Documento por cada adjunto no
                                    inline. El binario no se duplica.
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
        </AppLayout>
    );
}

function AttachmentIcon({ mime }: { mime: string }) {
    const cls = 'size-5';

    if (mime === 'application/pdf') {
        return <FileType className={cls} aria-hidden />;
    }

    if (mime.startsWith('image/')) {
        return <FileImage className={cls} aria-hidden />;
    }

    if (mime === 'message/rfc822') {
        return <Mail className={cls} aria-hidden />;
    }

    if (
        mime.includes('zip') ||
        mime.includes('rar') ||
        mime.includes('tar') ||
        mime.includes('compress')
    ) {
        return <FileArchive className={cls} aria-hidden />;
    }

    if (
        mime.includes('excel') ||
        mime.includes('spreadsheet') ||
        mime.includes('csv')
    ) {
        return <FileSpreadsheet className={cls} aria-hidden />;
    }

    if (
        mime.startsWith('text/') ||
        mime === 'application/json' ||
        mime === 'application/xml' ||
        mime.includes('word') ||
        mime.includes('document')
    ) {
        return <FileText className={cls} aria-hidden />;
    }

    return <FileIcon className={cls} aria-hidden />;
}

function isPreviewableMime(mime: string): boolean {
    return (
        mime === 'application/pdf' ||
        mime.startsWith('image/') ||
        mime.startsWith('text/') ||
        mime === 'message/rfc822'
    );
}

/**
 * Tarjeta compacta de adjunto (estilo Gmail / Outlook). Click en la
 * tarjeta = descarga directa. Botón secundario "Vista previa" abre el
 * adjunto en una pestaña nueva (solo para mimes que el navegador
 * puede renderizar inline).
 */
function AttachmentChip({ attachment: a }: { attachment: Attachment }) {
    const previewUrl = `/email/adjuntos/${a.id}/preview`;
    const downloadUrl = `/email/adjuntos/${a.id}/descargar`;
    const canPreview = isPreviewableMime(a.mime_type);

    return (
        <div className="group flex items-center gap-3 rounded-md border bg-card p-3 transition-colors hover:border-primary/40 hover:bg-muted/40">
            <a
                href={downloadUrl}
                className="flex min-w-0 flex-1 items-center gap-3"
                title={`Descargar ${a.filename}`}
            >
                <span className="flex size-10 shrink-0 items-center justify-center rounded-md border bg-muted text-muted-foreground">
                    <AttachmentIcon mime={a.mime_type} />
                </span>
                <span className="min-w-0 flex-1">
                    <span className="block truncate text-sm font-medium">
                        {a.filename}
                    </span>
                    <span className="block text-xs text-muted-foreground">
                        {a.size_bytes > 0 ? fmtSize(a.size_bytes) : a.mime_type}
                        {a.document_id && ' · en gestor'}
                    </span>
                </span>
            </a>

            <div className="flex shrink-0 items-center gap-1 opacity-0 transition-opacity group-hover:opacity-100 focus-within:opacity-100">
                {canPreview && (
                    <Button asChild variant="ghost" size="sm" title="Vista previa">
                        <a
                            href={previewUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <Eye className="size-4" aria-hidden />
                        </a>
                    </Button>
                )}
                <Button asChild variant="ghost" size="sm" title="Descargar">
                    <a href={downloadUrl}>
                        <Download className="size-4" aria-hidden />
                    </a>
                </Button>
            </div>
        </div>
    );
}

function EmailBody({
    body,
    preview,
}: {
    body: MessageBody;
    preview: string | null;
}) {
    if (body.html) {
        return <HtmlFrame html={body.html} />;
    }

    if (body.text) {
        return (
            <div className="rounded-md border bg-card p-4 text-sm leading-relaxed whitespace-pre-wrap">
                {body.text}
            </div>
        );
    }

    return (
        <div className="rounded-md border bg-card p-4 text-sm whitespace-pre-wrap">
            {preview ?? (
                <span className="text-muted-foreground">
                    (sin contenido disponible)
                </span>
            )}
        </div>
    );
}

function HtmlFrame({ html }: { html: string }) {
    // CSP estricto en el sandbox: sin scripts, sin fetches, sin
    // formularios. Las imágenes (remotas e inline) sí se permiten
    // por defecto — los emails normalmente las incluyen y bloquearlas
    // perjudica más la lectura que el riesgo de tracking justifica.
    const csp = `<meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data: cid: https: http:; style-src 'unsafe-inline'; font-src data:; media-src data: cid:;">`;
    const baseStyles = `
        <style>
            html, body { margin: 0; padding: 1rem; }
            body {
                font-family: -apple-system, system-ui, sans-serif;
                font-size: 14px;
                line-height: 1.5;
                color: #1a1a1a;
                word-wrap: break-word;
            }
            img { max-width: 100%; height: auto; }
            a { color: #0066cc; }
            pre, code { white-space: pre-wrap; word-break: break-word; }
            table { max-width: 100%; }
        </style>
    `;
    const srcDoc = `<!doctype html><html><head><meta charset="utf-8">${csp}${baseStyles}</head><body>${html}</body></html>`;

    return (
        <iframe
            title="Contenido del email"
            srcDoc={srcDoc}
            sandbox=""
            className="min-h-[480px] w-full rounded-md border bg-card"
        />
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
