import { useForm } from '@inertiajs/react';
import { FileUp, Trash2, UploadCloud } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Progress } from '@/components/ui/progress';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';

const DEFAULT_ACCEPT =
    '.pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.txt,.eml';

const DEFAULT_MAX_SIZE_MB = 50;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    documentId: number;
    documentTitle: string;
    currentVersion: number;
    acceptAttribute?: string;
    maxSizeMb?: number;
    onSuccess?: () => void;
};

type VersionFormData = {
    file: File | null;
    change_note: string;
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

/**
 * Dialog para subir una nueva versión de un documento existente.
 *
 * El backend (POST /documentos/{id}/versiones) espera multipart con:
 *  - `file`: el binario nuevo.
 *  - `change_note`: texto opcional describiendo el cambio.
 */
export function NewVersionDialog({
    open,
    onOpenChange,
    documentId,
    documentTitle,
    currentVersion,
    acceptAttribute = DEFAULT_ACCEPT,
    maxSizeMb = DEFAULT_MAX_SIZE_MB,
    onSuccess,
}: Props) {
    const inputRef = useRef<HTMLInputElement | null>(null);
    const [dragActive, setDragActive] = useState(false);
    const [clientError, setClientError] = useState<string | null>(null);
    const [progress, setProgress] = useState<number | null>(null);

    const form = useForm<VersionFormData>({ file: null, change_note: '' });

    useEffect(() => {
        if (!open) {
            return;
        }

        form.setData({ file: null, change_note: '' });
        form.clearErrors();
        // eslint-disable-next-line react-hooks/set-state-in-effect
        setClientError(null);

        setProgress(null);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const acceptFile = (file: File) => {
        if (file.size > maxSizeMb * 1024 * 1024) {
            setClientError(
                `El archivo supera el tamaño máximo (${maxSizeMb} MB).`,
            );

            return;
        }

        setClientError(null);
        form.setData('file', file);
    };

    const handleInputChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];

        if (file) {
            acceptFile(file);
        }
    };

    const handleDrop = (e: React.DragEvent<HTMLDivElement>) => {
        e.preventDefault();
        e.stopPropagation();
        setDragActive(false);
        const file = e.dataTransfer.files?.[0];

        if (file) {
            acceptFile(file);
        }
    };

    const handleDragOver = (e: React.DragEvent<HTMLDivElement>) => {
        e.preventDefault();
        e.stopPropagation();
        setDragActive(true);
    };

    const handleDragLeave = (e: React.DragEvent<HTMLDivElement>) => {
        e.preventDefault();
        e.stopPropagation();
        setDragActive(false);
    };

    const removeFile = () => {
        form.setData('file', null);

        if (inputRef.current) {
            inputRef.current.value = '';
        }
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        if (!form.data.file) {
            setClientError('Selecciona un archivo.');

            return;
        }

        const payload = {
            file: form.data.file,
            change_note: form.data.change_note || null,
        };

        form.transform(() => payload);
        setProgress(0);

        form.post(`/documentos/${documentId}/versiones`, {
            forceFormData: true,
            preserveScroll: true,
            onProgress: (event) => {
                if (event && typeof event.percentage === 'number') {
                    setProgress(event.percentage);
                }
            },
            onSuccess: () => {
                setProgress(null);
                onSuccess?.();
                onOpenChange(false);
            },
            onError: () => setProgress(null),
            onFinish: () => setProgress(null),
        });
    };

    const file = form.data.file;
    const isUploading = form.processing;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Subir nueva versión</DialogTitle>
                    <DialogDescription>
                        Documento: <strong>{documentTitle}</strong>. Versión
                        actual: v{currentVersion}. La nueva versión será v
                        {currentVersion + 1}.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="grid gap-4">
                    {!file ? (
                        <div
                            role="button"
                            tabIndex={0}
                            onClick={() => inputRef.current?.click()}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter' || e.key === ' ') {
                                    e.preventDefault();
                                    inputRef.current?.click();
                                }
                            }}
                            onDrop={handleDrop}
                            onDragOver={handleDragOver}
                            onDragEnter={handleDragOver}
                            onDragLeave={handleDragLeave}
                            className={cn(
                                'flex cursor-pointer flex-col items-center justify-center gap-2 rounded-md border-2 border-dashed px-4 py-8 text-center transition-colors',
                                dragActive
                                    ? 'border-primary bg-primary/5'
                                    : 'border-input bg-muted/30 hover:bg-muted/60',
                            )}
                        >
                            <UploadCloud
                                className="size-6 text-muted-foreground"
                                aria-hidden
                            />
                            <p className="text-sm">
                                Suelta o haz clic para seleccionar un archivo
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Máx. {maxSizeMb} MB.
                            </p>
                        </div>
                    ) : (
                        <div className="flex items-center justify-between gap-3 rounded-md border bg-muted/40 px-3 py-2">
                            <div className="flex min-w-0 items-center gap-2">
                                <FileUp
                                    className="size-5 shrink-0 text-muted-foreground"
                                    aria-hidden
                                />
                                <div className="min-w-0">
                                    <p
                                        className="truncate text-sm font-medium"
                                        title={file.name}
                                    >
                                        {file.name}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {bytesToHuman(file.size)}
                                    </p>
                                </div>
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={removeFile}
                                disabled={isUploading}
                                aria-label="Quitar archivo"
                            >
                                <Trash2 className="h-4 w-4" />
                            </Button>
                        </div>
                    )}

                    <input
                        ref={inputRef}
                        type="file"
                        accept={acceptAttribute}
                        onChange={handleInputChange}
                        className="hidden"
                        aria-hidden
                    />

                    {clientError && (
                        <Alert variant="destructive">
                            <AlertTitle>Archivo no válido</AlertTitle>
                            <AlertDescription>{clientError}</AlertDescription>
                        </Alert>
                    )}
                    <InputError message={form.errors.file as string} />

                    <div className="grid gap-2">
                        <Label htmlFor="change_note">Nota de cambio</Label>
                        <Textarea
                            id="change_note"
                            rows={3}
                            className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                            value={form.data.change_note}
                            onChange={(e) =>
                                form.setData('change_note', e.target.value)
                            }
                            maxLength={500}
                            placeholder="p.ej. corrección de erratas, firmado por el cliente…"
                        />
                        <InputError message={form.errors.change_note} />
                    </div>

                    {progress !== null && (
                        <div className="grid gap-1">
                            <Progress value={progress} aria-label="Subiendo" />
                            <p className="text-xs text-muted-foreground">
                                Subiendo… {Math.round(progress)} %
                            </p>
                        </div>
                    )}
                </form>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                        disabled={isUploading}
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="button"
                        onClick={submit}
                        disabled={isUploading || !form.data.file}
                    >
                        {isUploading && (
                            <Spinner className="mr-2 size-4" aria-hidden />
                        )}
                        {isUploading ? 'Subiendo…' : 'Subir versión'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
