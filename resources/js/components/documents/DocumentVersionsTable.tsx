import { Badge } from '@/components/ui/badge';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { DocumentVersionResource } from '@/types/documents';

type Props = {
    versions: DocumentVersionResource[];
    currentVersion: number;
    selectedVersion?: number;
    onSelect?: (version: number) => void;
};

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

function uploaderName(version: DocumentVersionResource): string {
    if (version.uploaded_by?.name) {
        return version.uploaded_by.name;
    }

    if (version.uploaded_by_name) {
        return version.uploaded_by_name;
    }

    return '—';
}

/**
 * Lista de versiones del documento. Solo lectura: la subida de una nueva
 * versión la gestiona `NewVersionDialog` desde el header de la página.
 */
export function DocumentVersionsTable({
    versions,
    currentVersion,
    selectedVersion,
    onSelect,
}: Props) {
    if (versions.length === 0) {
        return (
            <p className="rounded-md border border-dashed py-6 text-center text-xs text-muted-foreground">
                No hay versiones registradas todavía.
            </p>
        );
    }

    return (
        <div className="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead className="w-[80px]">Versión</TableHead>
                        <TableHead>Subido por</TableHead>
                        <TableHead>Tamaño</TableHead>
                        <TableHead>Tipo</TableHead>
                        <TableHead>Nota</TableHead>
                        <TableHead className="text-right">Fecha</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {versions.map((version) => {
                        const isCurrent = version.version === currentVersion;
                        const isSelected =
                            selectedVersion !== undefined &&
                            version.version === selectedVersion;

                        return (
                            <TableRow
                                key={version.id}
                                data-state={isSelected ? 'selected' : undefined}
                                onClick={() => onSelect?.(version.version)}
                                className={
                                    onSelect
                                        ? 'cursor-pointer transition-colors hover:bg-muted/50'
                                        : ''
                                }
                                title={
                                    onSelect
                                        ? 'Pulsa para previsualizar esta versión'
                                        : undefined
                                }
                            >
                                <TableCell className="font-mono">
                                    <span className="inline-flex items-center gap-1">
                                        v{version.version}
                                        {isCurrent && (
                                            <Badge
                                                variant="default"
                                                className="text-[10px]"
                                            >
                                                actual
                                            </Badge>
                                        )}
                                        {isSelected && !isCurrent && (
                                            <Badge
                                                variant="outline"
                                                className="text-[10px]"
                                            >
                                                en visor
                                            </Badge>
                                        )}
                                    </span>
                                </TableCell>
                                <TableCell className="text-sm">
                                    {uploaderName(version)}
                                </TableCell>
                                <TableCell className="text-sm text-muted-foreground">
                                    {bytesToHuman(version.size_bytes)}
                                </TableCell>
                                <TableCell className="font-mono text-sm text-muted-foreground">
                                    {version.mime_type}
                                </TableCell>
                                <TableCell className="text-sm">
                                    {version.change_note ?? (
                                        <span className="text-muted-foreground">
                                            —
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell className="text-right text-xs text-muted-foreground">
                                    {formatDate(version.created_at)}
                                </TableCell>
                            </TableRow>
                        );
                    })}
                </TableBody>
            </Table>
        </div>
    );
}
