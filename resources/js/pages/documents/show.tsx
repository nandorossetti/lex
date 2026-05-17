import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ChevronDown,
    ChevronUp,
    Download,
    FileText,
    Sparkles,
    Trash2,
    UploadCloud,
} from 'lucide-react';
import { useMemo, useState } from 'react';

import { ConfirmDialog } from '@/components/confirm-dialog';
import { DocumentConfidentialityBadge } from '@/components/documents/DocumentConfidentialityBadge';
import { DocumentPreview } from '@/components/documents/DocumentPreview';
import { DocumentVersionsTable } from '@/components/documents/DocumentVersionsTable';
import { NewVersionDialog } from '@/components/documents/NewVersionDialog';
import { OcrStatusBadge } from '@/components/documents/OcrStatusBadge';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Separator } from '@/components/ui/separator';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import type { ConfidentialityLevel } from '@/types/cases';
import type {
    DocumentOptions,
    DocumentPermissions,
    DocumentResource,
    DocumentVersionResource,
} from '@/types/documents';

type Props = {
    document: DocumentResource;
    versions: DocumentVersionResource[];
    permissions: DocumentPermissions;
    /**
     * Catálogos para traducir tipo, estado, confidencialidad y OCR.
     *
     * Marcado opcional porque el ShowController de la Fase 4 todavía no los
     * envía; cuando se amplíe, esta página los empleará. Mientras tanto el
     * componente cae a mostrar el slug crudo.
     */
    options?: DocumentOptions;
};

function formatDate(value: string | null | undefined): string {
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

function formatDateOnly(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    try {
        return new Date(value).toLocaleDateString('es-ES');
    } catch {
        return value;
    }
}

function bytesToHuman(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    const kb = bytes / 1024;

    if (kb < 1024) {
        return `${kb.toFixed(1)} KB`;
    }

    const mb = kb / 1024;

    return `${mb.toFixed(2)} MB`;
}

function findLabel(
    value: string,
    options: { value: string; label: string }[] | undefined,
): string {
    if (!options) {
        return value;
    }

    return options.find((o) => o.value === value)?.label ?? value;
}

function truncateChecksum(checksum: string | null): string {
    if (!checksum) {
        return '—';
    }

    return checksum.length > 16
        ? `${checksum.slice(0, 8)}…${checksum.slice(-8)}`
        : checksum;
}

export default function DocumentShow({
    document,
    versions,
    permissions,
    options,
}: Props) {
    const [versionsOpen, setVersionsOpen] = useState(false);
    const [newVersionOpen, setNewVersionOpen] = useState(false);
    // Versión a previsualizar. Por defecto, la actual.
    const [selectedVersion, setSelectedVersion] = useState<number>(
        document.current_version,
    );
    const reanalyzeForm = useForm({});
    const launchOcr = () =>
        reanalyzeForm.post(`/documentos/${document.id}/analizar`, {
            preserveScroll: true,
        });

    const breadcrumbs: BreadcrumbItem[] = useMemo(() => {
        const crumbs: BreadcrumbItem[] = [
            { title: 'Expedientes', href: '/expedientes' },
        ];

        if (document.case) {
            crumbs.push({
                title: `Expediente ${document.case.number}`,
                href: `/expedientes/${document.case.id}`,
            });
        }

        crumbs.push({
            title: document.title,
            href: `/documentos/${document.id}`,
        });

        return crumbs;
    }, [document.case, document.id, document.title]);

    const [confirmDeleteOpen, setConfirmDeleteOpen] = useState(false);

    const handleDelete = () => setConfirmDeleteOpen(true);

    const confirmDelete = () => {
        router.delete(`/documentos/${document.id}`, {
            preserveScroll: true,
            onFinish: () => setConfirmDeleteOpen(false),
        });
    };

    const effectiveLevel = (document.effective_confidentiality ??
        document.confidentiality_level) as ConfidentialityLevel;

    const downloadUrl = `/documentos/${document.id}/descargar`;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={document.title} />

            <div className="flex flex-col gap-6 p-3 lg:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="space-y-2">
                        <Heading
                            title={document.title}
                            description={document.original_filename}
                        />
                        <div className="flex flex-wrap items-center gap-2">
                            <DocumentConfidentialityBadge
                                level={effectiveLevel}
                            />
                            <OcrStatusBadge status={document.ocr_status} />
                            <span className="inline-flex items-center rounded-md border border-input px-2 py-0.5 text-xs font-medium">
                                {findLabel(
                                    document.document_type,
                                    options?.document_types,
                                )}
                            </span>
                            <span className="inline-flex items-center rounded-md border border-input px-2 py-0.5 text-xs font-medium">
                                {findLabel(document.status, options?.statuses)}
                            </span>
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {document.case && (
                            <Button variant="outline" asChild>
                                <Link href={`/expedientes/${document.case.id}`}>
                                    <ArrowLeft className="mr-2 h-4 w-4" />
                                    Volver al expediente
                                </Link>
                            </Button>
                        )}
                        {permissions.canDownload && (
                            <Button asChild>
                                <a href={downloadUrl}>
                                    <Download className="mr-2 h-4 w-4" />
                                    Descargar
                                </a>
                            </Button>
                        )}
                        {permissions.canUploadVersion && (
                            <Button
                                variant="outline"
                                onClick={launchOcr}
                                disabled={
                                    reanalyzeForm.processing ||
                                    document.ocr_status === 'processing'
                                }
                                title="Extraer texto y metadatos con IA"
                            >
                                <Sparkles
                                    className={`mr-2 h-4 w-4 ${
                                        reanalyzeForm.processing ||
                                        document.ocr_status === 'processing'
                                            ? 'animate-pulse'
                                            : ''
                                    }`}
                                />
                                {document.ocr_status === 'done'
                                    ? 'Reanalizar'
                                    : document.ocr_status === 'processing'
                                      ? 'Analizando…'
                                      : 'Analizar con IA'}
                            </Button>
                        )}
                        {permissions.canUploadVersion && (
                            <Button
                                variant="outline"
                                onClick={() => setNewVersionOpen(true)}
                            >
                                <UploadCloud className="mr-2 h-4 w-4" />
                                Nueva versión
                            </Button>
                        )}
                        {permissions.canDelete && (
                            <Button
                                variant="outline"
                                onClick={handleDelete}
                                className="text-destructive hover:text-destructive"
                            >
                                <Trash2 className="mr-2 h-4 w-4" />
                                Eliminar
                            </Button>
                        )}
                    </div>
                </div>

                <div className="grid gap-6 lg:grid-cols-12">
                    {/* Preview */}
                    <div className="lg:col-span-8">
                        {selectedVersion !== document.current_version && (
                            <div className="mb-2 flex items-center justify-between rounded-md border border-warning/40 bg-warning/10 px-3 py-2 text-xs text-warning">
                                <span>
                                    Mostrando versión histórica{' '}
                                    <strong>v{selectedVersion}</strong>
                                </span>
                                <button
                                    type="button"
                                    onClick={() =>
                                        setSelectedVersion(
                                            document.current_version,
                                        )
                                    }
                                    className="underline-offset-2 hover:underline"
                                >
                                    Volver a la actual
                                </button>
                            </div>
                        )}
                        <DocumentPreview
                            documentId={document.id}
                            title={document.title}
                            mimeType={
                                versions.find(
                                    (v) => v.version === selectedVersion,
                                )?.mime_type ?? document.mime_type
                            }
                            canDownload={permissions.canDownload}
                            version={selectedVersion}
                            currentVersion={document.current_version}
                        />
                    </div>

                    {/* Sidebar */}
                    <div className="space-y-4 lg:col-span-4">
                        {document.summary && (
                            <Card className="border-warning/40 bg-warning/5">
                                <CardHeader className="pb-2">
                                    <CardTitle className="flex items-center gap-2 text-sm text-warning">
                                        <Sparkles
                                            className="size-4"
                                            aria-hidden
                                        />
                                        Resumen del documento
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <p className="text-sm leading-relaxed whitespace-pre-line">
                                        {document.summary}
                                    </p>
                                </CardContent>
                            </Card>
                        )}

                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <FileText
                                        className="size-4 text-muted-foreground"
                                        aria-hidden
                                    />
                                    Información del documento
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-3 text-sm">
                                <Field label="Tipo">
                                    {findLabel(
                                        document.document_type,
                                        options?.document_types,
                                    )}
                                </Field>
                                <Field label="Estado">
                                    {findLabel(
                                        document.status,
                                        options?.statuses,
                                    )}
                                </Field>
                                <Field label="Fecha del documento">
                                    {formatDateOnly(document.document_date)}
                                </Field>
                                <Separator />
                                <Field label="Tamaño">
                                    {bytesToHuman(document.size_bytes)}
                                </Field>
                                <Field label="Mime">
                                    <span className="font-mono text-sm">
                                        {document.mime_type}
                                    </span>
                                </Field>
                                <Field label="Checksum">
                                    <span
                                        className="font-mono text-sm"
                                        title={document.checksum ?? ''}
                                    >
                                        {truncateChecksum(document.checksum)}
                                    </span>
                                </Field>
                                <Field label="Versión actual">
                                    v{document.current_version}
                                </Field>
                                <Separator />
                                <Field label="Subido por">
                                    {document.uploader?.name ?? '—'}
                                </Field>
                                {document.created_at && (
                                    <Field label="Creado">
                                        {formatDate(document.created_at)}
                                    </Field>
                                )}
                                {document.updated_at && (
                                    <Field label="Última actualización">
                                        {formatDate(document.updated_at)}
                                    </Field>
                                )}
                                {document.case && (
                                    <Field label="Expediente">
                                        <Link
                                            href={`/expedientes/${document.case.id}`}
                                            className="font-mono text-sm hover:underline"
                                        >
                                            {document.case.number}
                                            {document.case.title
                                                ? ` · ${document.case.title}`
                                                : ''}
                                        </Link>
                                    </Field>
                                )}
                                {document.client && (
                                    <Field label="Cliente">
                                        <Link
                                            href={`/clientes/${document.client.id}`}
                                            className="hover:underline"
                                        >
                                            {document.client.display_name ??
                                                `Cliente #${document.client.id}`}
                                        </Link>
                                    </Field>
                                )}
                            </CardContent>
                        </Card>

                        {/* Versiones colapsable */}
                        <Card>
                            <CardHeader>
                                <button
                                    type="button"
                                    onClick={() => setVersionsOpen((o) => !o)}
                                    className="flex w-full items-center justify-between gap-2 text-left"
                                    aria-expanded={versionsOpen}
                                >
                                    <CardTitle className="text-base">
                                        Versiones ({versions.length})
                                    </CardTitle>
                                    {versionsOpen ? (
                                        <ChevronUp
                                            className="size-4 text-muted-foreground"
                                            aria-hidden
                                        />
                                    ) : (
                                        <ChevronDown
                                            className="size-4 text-muted-foreground"
                                            aria-hidden
                                        />
                                    )}
                                </button>
                            </CardHeader>
                            {versionsOpen && (
                                <CardContent>
                                    <DocumentVersionsTable
                                        versions={versions}
                                        currentVersion={
                                            document.current_version
                                        }
                                        selectedVersion={selectedVersion}
                                        onSelect={setSelectedVersion}
                                    />
                                </CardContent>
                            )}
                        </Card>
                    </div>
                </div>
            </div>

            {permissions.canUploadVersion && (
                <NewVersionDialog
                    open={newVersionOpen}
                    onOpenChange={setNewVersionOpen}
                    documentId={document.id}
                    documentTitle={document.title}
                    currentVersion={document.current_version}
                />
            )}

            <ConfirmDialog
                open={confirmDeleteOpen}
                onOpenChange={setConfirmDeleteOpen}
                title="Eliminar documento"
                description={`Vas a eliminar el documento "${document.title}". La acción quedará registrada en auditoría.`}
                confirmLabel="Eliminar"
                variant="destructive"
                onConfirm={confirmDelete}
            />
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
        <div className="grid grid-cols-[120px_1fr] items-baseline gap-2">
            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {label}
            </p>
            <div className="text-sm">{children}</div>
        </div>
    );
}
