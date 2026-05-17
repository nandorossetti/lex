import { Download, FileQuestion } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type Props = {
    documentId: number;
    title: string;
    mimeType: string;
    canDownload?: boolean;
    className?: string;
    /** Versión a previsualizar. Omitir o pasar `currentVersion` sirve la actual. */
    version?: number;
    currentVersion?: number;
};

function isPdf(mime: string): boolean {
    return mime === 'application/pdf';
}

function isImage(mime: string): boolean {
    return mime.startsWith('image/');
}

/**
 * Visualiza el contenido del documento embebido cuando el navegador lo
 * soporta nativamente (PDF, imagen). Para el resto de mimes (Word, Excel,
 * email…), mostramos un placeholder con CTA de descarga.
 *
 * El backend resuelve `/documentos/{id}/preview` con `Content-Disposition:
 * inline` y maneja la auditoría/permisos. Si el usuario no tiene
 * `canDownload`, no exponemos el botón pero sí el embed (la policy de
 * `view` se valida server-side de todos modos).
 */
export function DocumentPreview({
    documentId,
    title,
    mimeType,
    canDownload = true,
    className,
    version,
    currentVersion,
}: Props) {
    // El query `?version=N` deja al backend servir el binario de esa
    // versión. Si coincide con la actual o no se pasa, omitimos el
    // param para mantener URLs limpias en el caso común.
    const versionQuery =
        version !== undefined && version !== currentVersion
            ? `?version=${version}`
            : '';
    const previewUrl = `/documentos/${documentId}/preview${versionQuery}`;
    const downloadUrl = `/documentos/${documentId}/descargar${versionQuery}`;

    if (isPdf(mimeType)) {
        return (
            <div
                className={cn(
                    'h-[70vh] w-full overflow-hidden rounded-md border bg-muted',
                    className,
                )}
            >
                <iframe
                    src={previewUrl}
                    title={`Vista previa de ${title}`}
                    loading="lazy"
                    className="h-full w-full"
                />
            </div>
        );
    }

    if (isImage(mimeType)) {
        return (
            <div
                className={cn(
                    'flex max-h-[70vh] w-full items-center justify-center overflow-hidden rounded-md border bg-muted',
                    className,
                )}
            >
                <img
                    src={previewUrl}
                    alt={title}
                    loading="lazy"
                    decoding="async"
                    className="max-h-[70vh] w-auto object-contain"
                />
            </div>
        );
    }

    return (
        <div
            className={cn(
                'flex flex-col items-center justify-center gap-3 rounded-md border border-dashed bg-muted/40 px-6 py-16 text-center',
                className,
            )}
        >
            <FileQuestion
                className="size-10 text-muted-foreground"
                aria-hidden
            />
            <p className="text-sm font-medium">Sin previsualización</p>
            <p className="max-w-md text-xs text-muted-foreground">
                Este formato ({mimeType || 'desconocido'}) no se puede mostrar
                directamente en el navegador. Descarga el documento para abrirlo
                con la aplicación adecuada.
            </p>
            {canDownload && (
                <Button asChild variant="outline" size="sm">
                    <a href={downloadUrl}>
                        <Download className="mr-2 size-4" aria-hidden />
                        Descargar
                    </a>
                </Button>
            )}
        </div>
    );
}
