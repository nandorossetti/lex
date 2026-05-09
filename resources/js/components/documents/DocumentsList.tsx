import { Link, router } from '@inertiajs/react';
import { Download, FileText, Filter, Plus, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';

import { ConfirmDialog } from '@/components/confirm-dialog';
import { DocumentConfidentialityBadge } from '@/components/documents/DocumentConfidentialityBadge';
import { DocumentUploadDropzone } from '@/components/documents/DocumentUploadDropzone';
import { OcrStatusBadge } from '@/components/documents/OcrStatusBadge';
import { Button } from '@/components/ui/button';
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
import type { ConfidentialityLevel } from '@/types/cases';
import type { EnumOption } from '@/types/clients';
import type {
    DocumentOptions,
    DocumentSummary,
    DocumentsTabPermissions,
    OcrStatus,
} from '@/types/documents';

const ALL = '__all__';

type Props = {
    caseId: number;
    documents: DocumentSummary[];
    options: DocumentOptions;
    permissions: DocumentsTabPermissions;
    /** Si el caso está archivado, ocultamos las acciones de subida y borrado. */
    archived?: boolean;
};

function formatDate(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    try {
        return new Date(value).toLocaleDateString('es-ES');
    } catch {
        return value;
    }
}

function findLabel(value: string, options: EnumOption[]): string {
    return options.find((o) => o.value === value)?.label ?? value;
}

export function DocumentsList({
    caseId,
    documents,
    options,
    permissions,
    archived = false,
}: Props) {
    const [uploadOpen, setUploadOpen] = useState(false);
    const [filterType, setFilterType] = useState<string>('');
    const [filterOcr, setFilterOcr] = useState<string>('');

    const filtered = useMemo(() => {
        return documents.filter((doc) => {
            if (filterType && doc.document_type !== filterType) {
                return false;
            }

            if (filterOcr && doc.ocr_status !== filterOcr) {
                return false;
            }

            return true;
        });
    }, [documents, filterType, filterOcr]);

    const isFiltered = Boolean(filterType || filterOcr);

    const [docToDelete, setDocToDelete] = useState<DocumentSummary | null>(
        null,
    );

    const handleDelete = (doc: DocumentSummary) => {
        setDocToDelete(doc);
    };

    const confirmDelete = () => {
        if (!docToDelete) {
            return;
        }

        router.delete(`/documentos/${docToDelete.id}`, {
            preserveScroll: true,
            onFinish: () => setDocToDelete(null),
        });
    };

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="inline-flex items-center gap-1 text-xs text-muted-foreground">
                        <Filter className="size-3" aria-hidden />
                        Filtros
                    </span>
                    <Select
                        value={filterType === '' ? ALL : filterType}
                        onValueChange={(v) => setFilterType(v === ALL ? '' : v)}
                    >
                        <SelectTrigger
                            className="w-[200px]"
                            aria-label="Filtrar por tipo documental"
                        >
                            <SelectValue placeholder="Todos los tipos" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>Todos los tipos</SelectItem>
                            {options.document_types.map((opt) => (
                                <SelectItem key={opt.value} value={opt.value}>
                                    {opt.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Select
                        value={filterOcr === '' ? ALL : filterOcr}
                        onValueChange={(v) => setFilterOcr(v === ALL ? '' : v)}
                    >
                        <SelectTrigger
                            className="w-[180px]"
                            aria-label="Filtrar por OCR"
                        >
                            <SelectValue placeholder="Cualquier OCR" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>Cualquier OCR</SelectItem>
                            <SelectItem value="pending">Pendiente</SelectItem>
                            <SelectItem value="processing">
                                En proceso
                            </SelectItem>
                            <SelectItem value="done">Completado</SelectItem>
                            <SelectItem value="failed">Fallido</SelectItem>
                            <SelectItem value="skipped">Omitido</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                {permissions.canUpload && !archived && (
                    <Button size="sm" onClick={() => setUploadOpen(true)}>
                        <Plus className="mr-1 size-4" />
                        Subir documento
                    </Button>
                )}
            </div>

            <div className="rounded-md border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Título</TableHead>
                            <TableHead>Tipo</TableHead>
                            <TableHead>Versión</TableHead>
                            <TableHead>OCR</TableHead>
                            <TableHead>Confidencialidad</TableHead>
                            <TableHead>Subido por</TableHead>
                            <TableHead>Fecha</TableHead>
                            <TableHead className="text-right">
                                Acciones
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {filtered.length === 0 && (
                            <TableRow>
                                <TableCell
                                    colSpan={8}
                                    className="py-12 text-center"
                                >
                                    <EmptyState
                                        isFiltered={isFiltered}
                                        canUpload={
                                            permissions.canUpload && !archived
                                        }
                                        onUpload={() => setUploadOpen(true)}
                                    />
                                </TableCell>
                            </TableRow>
                        )}
                        {filtered.map((doc) => {
                            const uploader =
                                doc.uploader?.name ?? doc.uploader_name ?? null;

                            return (
                                <TableRow key={doc.id}>
                                    <TableCell className="max-w-[260px]">
                                        <Link
                                            href={`/documentos/${doc.id}`}
                                            className="inline-flex items-center gap-1.5 truncate font-medium hover:underline"
                                            title={doc.title}
                                        >
                                            <FileText
                                                className="size-3.5 shrink-0 text-muted-foreground"
                                                aria-hidden
                                            />
                                            <span className="truncate">
                                                {doc.title}
                                            </span>
                                        </Link>
                                    </TableCell>
                                    <TableCell>
                                        <span className="inline-flex items-center rounded-md border border-input px-2 py-0.5 text-xs font-medium">
                                            {findLabel(
                                                doc.document_type,
                                                options.document_types,
                                            )}
                                        </span>
                                    </TableCell>
                                    <TableCell className="font-mono text-xs">
                                        v{doc.current_version}
                                    </TableCell>
                                    <TableCell>
                                        <OcrStatusBadge
                                            status={doc.ocr_status as OcrStatus}
                                            showIcon
                                        />
                                    </TableCell>
                                    <TableCell>
                                        {doc.confidentiality_level ? (
                                            <DocumentConfidentialityBadge
                                                level={
                                                    doc.confidentiality_level as ConfidentialityLevel
                                                }
                                                showIcon={false}
                                            />
                                        ) : (
                                            <span className="text-xs text-muted-foreground">
                                                —
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-sm">
                                        {uploader ?? (
                                            <span className="text-muted-foreground">
                                                —
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-sm text-muted-foreground">
                                        {formatDate(
                                            doc.document_date ?? doc.created_at,
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <div className="inline-flex items-center gap-1">
                                            {doc.can_download !== false && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    asChild
                                                    aria-label={`Descargar ${doc.title}`}
                                                >
                                                    <a
                                                        href={`/documentos/${doc.id}/descargar`}
                                                    >
                                                        <Download className="h-4 w-4" />
                                                    </a>
                                                </Button>
                                            )}
                                            {doc.can_delete && !archived && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        handleDelete(doc)
                                                    }
                                                    aria-label={`Eliminar ${doc.title}`}
                                                >
                                                    <Trash2 className="h-4 w-4 text-destructive" />
                                                </Button>
                                            )}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </Table>
            </div>

            {permissions.canUpload && (
                <DocumentUploadDropzone
                    open={uploadOpen}
                    onOpenChange={setUploadOpen}
                    caseId={caseId}
                    options={options}
                />
            )}

            <ConfirmDialog
                open={docToDelete !== null}
                onOpenChange={(o) => {
                    if (!o) {
                        setDocToDelete(null);
                    }
                }}
                title="Eliminar documento"
                description={
                    docToDelete
                        ? `Vas a eliminar el documento "${docToDelete.title}". La acción quedará registrada en auditoría.`
                        : ''
                }
                confirmLabel="Eliminar"
                variant="destructive"
                onConfirm={confirmDelete}
            />
        </div>
    );
}

function EmptyState({
    isFiltered,
    canUpload,
    onUpload,
}: {
    isFiltered: boolean;
    canUpload: boolean;
    onUpload: () => void;
}) {
    if (isFiltered) {
        return (
            <div className="flex flex-col items-center gap-2 text-muted-foreground">
                <FileText className="size-6" aria-hidden />
                <p className="text-sm">
                    Ningún documento coincide con los filtros. Prueba a cambiar
                    el tipo o el estado OCR.
                </p>
            </div>
        );
    }

    return (
        <div className="flex flex-col items-center gap-2 text-muted-foreground">
            <FileText className="size-6" aria-hidden />
            <p className="text-sm">
                Aún no se ha subido ningún documento al expediente.
            </p>
            {canUpload && (
                <Button size="sm" variant="outline" onClick={onUpload}>
                    <Plus className="mr-1 size-4" />
                    Subir el primero
                </Button>
            )}
        </div>
    );
}
