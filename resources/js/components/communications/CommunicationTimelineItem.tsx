import { Link, router } from '@inertiajs/react';
import { Download, FileText, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';

import { CommunicationDirectionBadge } from '@/components/communications/CommunicationDirectionBadge';
import { CommunicationTypeBadge } from '@/components/communications/CommunicationTypeBadge';
import { CommunicationVisibilityBadge } from '@/components/communications/CommunicationVisibilityBadge';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import type { CommunicationResource } from '@/types/communications';

type Props = {
    communication: CommunicationResource;
    onEdit?: (c: CommunicationResource) => void;
};

/**
 * Renderiza el HTML de una comunicación dentro de un iframe sandbox.
 * CSP estricto: sin scripts, sin fetches, sin formularios; imágenes
 * (data, cid y remotas) y estilos inline sí. Patrón equivalente al de
 * `email/show.tsx`.
 *
 * Mantenemos el `summary` en texto plano como fallback (que ya se
 * renderiza fuera de este componente) cuando no hay HTML.
 */
function CommunicationHtmlBody({ html }: { html: string }) {
    const csp = `<meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data: cid: https: http:; style-src 'unsafe-inline'; font-src data:; media-src data: cid:;">`;
    const baseStyles = `
        <style>
            html, body { margin: 0; padding: 0.75rem 1rem; }
            body {
                font-family: -apple-system, system-ui, sans-serif;
                font-size: 13px;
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
            title="Cuerpo del email"
            srcDoc={srcDoc}
            sandbox=""
            className="min-h-[320px] w-full rounded-md border bg-card"
        />
    );
}

function formatDateTime(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    try {
        return new Date(value).toLocaleString('es-ES', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return value;
    }
}

export function CommunicationTimelineItem({ communication, onEdit }: Props) {
    const [confirmOpen, setConfirmOpen] = useState(false);

    const handleDelete = () => setConfirmOpen(true);

    const confirmDelete = () => {
        router.delete(`/comunicaciones/${communication.id}`, {
            preserveScroll: true,
            onFinish: () => setConfirmOpen(false),
        });
    };

    return (
        <Card>
            <CardContent className="flex gap-4 pt-6">
                <div className="flex shrink-0">
                    <div className="flex size-9 items-center justify-center rounded-full border bg-muted/40">
                        <CommunicationTypeBadge
                            type={communication.type}
                            label=""
                            showIcon
                            className="border-0 bg-transparent p-0"
                        />
                    </div>
                </div>

                <div className="flex-1 space-y-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <CommunicationTypeBadge
                            type={communication.type}
                            label={communication.type_label}
                            showIcon={false}
                        />
                        <CommunicationDirectionBadge
                            direction={communication.direction}
                        />
                        <CommunicationVisibilityBadge
                            visibility={communication.visibility}
                        />
                        <span className="ml-auto text-xs text-muted-foreground">
                            {formatDateTime(communication.occurred_at)}
                        </span>
                    </div>

                    {communication.subject && (
                        <p className="text-sm font-semibold">
                            {communication.subject}
                        </p>
                    )}

                    {communication.body_html ? (
                        <CommunicationHtmlBody html={communication.body_html} />
                    ) : (
                        communication.summary && (
                            <p className="text-sm whitespace-pre-line text-muted-foreground">
                                {communication.summary}
                            </p>
                        )
                    )}

                    {communication.next_action && (
                        <div className="rounded-md border-l-2 border-warning/60 bg-warning/40 px-3 py-2 text-xs">
                            <p className="font-medium text-warning">
                                Próxima acción
                            </p>
                            <p className="mt-0.5 whitespace-pre-line text-warning/90">
                                {communication.next_action}
                            </p>
                        </div>
                    )}

                    {communication.attachments.length > 0 && (
                        <ul className="space-y-1 pt-1">
                            {communication.attachments.map((att) => (
                                <li
                                    key={att.id}
                                    className="flex items-center gap-2 text-xs"
                                >
                                    <FileText
                                        className="size-3 shrink-0 text-muted-foreground"
                                        aria-hidden
                                    />
                                    <Link
                                        href={`/documentos/${att.id}`}
                                        className="truncate hover:underline"
                                        title={att.title}
                                    >
                                        {att.title}
                                    </Link>
                                    {att.can_download && (
                                        <a
                                            href={`/documentos/${att.id}/descargar`}
                                            className="inline-flex items-center gap-0.5 text-muted-foreground hover:text-foreground"
                                            aria-label={`Descargar ${att.title}`}
                                        >
                                            <Download className="size-3" />
                                        </a>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}

                    <div className="flex items-center justify-between pt-1 text-xs text-muted-foreground">
                        <span>
                            Registrado por{' '}
                            <span className="font-medium text-foreground">
                                {communication.user?.name ?? '—'}
                            </span>
                            {communication.contact && (
                                <>
                                    {' · '}contacto{' '}
                                    <span className="font-medium text-foreground">
                                        {communication.contact.name}
                                    </span>
                                </>
                            )}
                        </span>
                        <div className="flex items-center gap-1">
                            {communication.can_edit && onEdit && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => onEdit(communication)}
                                    aria-label="Editar comunicación"
                                >
                                    <Pencil className="size-3.5" />
                                </Button>
                            )}
                            {communication.can_delete && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={handleDelete}
                                    aria-label="Eliminar comunicación"
                                >
                                    <Trash2 className="size-3.5 text-destructive" />
                                </Button>
                            )}
                        </div>
                    </div>
                </div>
            </CardContent>
            <ConfirmDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                title="Eliminar comunicación"
                description="Vas a eliminar esta comunicación. La acción quedará registrada en auditoría."
                confirmLabel="Eliminar"
                variant="destructive"
                onConfirm={confirmDelete}
            />
        </Card>
    );
}
