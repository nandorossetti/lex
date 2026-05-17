import { useForm } from '@inertiajs/react';
import axios from 'axios';
import { FileUp, Lock, Sparkles, Trash2, UploadCloud } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

import { DocumentTypeSelect } from '@/components/documents/DocumentTypeSelect';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Progress } from '@/components/ui/progress';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import type { ConfidentialityLevel } from '@/types/cases';
import type { EnumOption } from '@/types/clients';
import type {
    DocumentOptions,
    DocumentStatus,
    DocumentType,
} from '@/types/documents';

const NONE = '__none__';

const DEFAULT_ALLOWED_MIMES: string[] = [
    'application/pdf',
    'image/jpeg',
    'image/png',
    'image/webp',
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.ms-excel',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'text/plain',
    'message/rfc822',
];

const DEFAULT_ACCEPT =
    '.pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.txt,.eml';

const DEFAULT_MAX_SIZE_MB = 50;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    caseId: number;
    options: DocumentOptions;
    /** Whitelist de mime types. Por defecto, los que admite el backend. */
    allowedMimes?: string[];
    /** Tamaño máximo en MB. Debe coincidir con `lex.documents.max_size_mb`. */
    maxSizeMb?: number;
    /** Texto del input `accept` para el selector de archivos. */
    acceptAttribute?: string;
    onSuccess?: () => void;
};

type FormData = {
    title: string;
    document_type: DocumentType | '';
    status: DocumentStatus | '';
    document_date: string;
    confidentiality_level: ConfidentialityLevel | '';
    summary: string;
    // Pre-análisis IA cuando el usuario pulsa "Analizar". Se envía al
    // backend al subir para que el documento llegue ya en `done` sin
    // tener que encolar otro job. No se renderiza en UI.
    ocr_text: string;
    // JSON serializado (Inertia useForm no admite objetos arbitrarios
    // tipados como `unknown`). El backend hace json_decode.
    ocr_metadata_json: string;
    file: File | null;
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

function stripExtension(filename: string): string {
    const lastDot = filename.lastIndexOf('.');

    if (lastDot <= 0) {
        return filename;
    }

    return filename.slice(0, lastDot);
}

const STATUS_PLACEHOLDER = '(por defecto: Borrador)';
const CONFIDENTIALITY_PLACEHOLDER = '(heredar del expediente)';

/**
 * Dropzone + formulario lateral (Sheet) para subir un documento a un caso.
 *
 * - Drag & drop o click abre selector de archivos.
 * - Valida cliente: mime whitelist y tamaño máximo.
 * - Una vez seleccionado, el panel pide los metadatos obligatorios:
 *   título (required, default = filename sin ext), tipo (required),
 *   estado, fecha y confidencialidad.
 * - Submit con Inertia useForm + forceFormData. El progreso se muestra con
 *   `<Progress>`; si Inertia no expone el evento `progress` (depende del
 *   adapter en runtime), caemos a un spinner indefinido.
 */
export function DocumentUploadDropzone({
    open,
    onOpenChange,
    caseId,
    options,
    allowedMimes,
    maxSizeMb = DEFAULT_MAX_SIZE_MB,
    acceptAttribute = DEFAULT_ACCEPT,
    onSuccess,
}: Props) {
    const allowed = allowedMimes ?? DEFAULT_ALLOWED_MIMES;
    const maxBytes = maxSizeMb * 1024 * 1024;
    const inputRef = useRef<HTMLInputElement | null>(null);

    const [dragActive, setDragActive] = useState(false);
    const [clientError, setClientError] = useState<string | null>(null);
    const [progress, setProgress] = useState<number | null>(null);
    const [analyzing, setAnalyzing] = useState(false);
    const [analyzeMessage, setAnalyzeMessage] = useState<string | null>(null);
    const [analyzeFailed, setAnalyzeFailed] = useState(false);

    const initial: FormData = useMemo(
        () => ({
            title: '',
            document_type: '',
            status: '',
            document_date: '',
            confidentiality_level: '',
            summary: '',
            ocr_text: '',
            ocr_metadata_json: '',
            file: null,
        }),
        [],
    );

    const form = useForm<FormData>(initial);

    useEffect(() => {
        if (!open) {
            return;
        }

        // Reset al abrir el Sheet. Lo hacemos aquí (en effect) en vez de en
        // el handler `onOpenChange` porque también queremos cubrir cambios
        // controlados externamente (p.ej. tras un upload exitoso). El doble
        // setState es intencionado para limpiar errores y barra de progreso.
        form.setData(initial);
        form.clearErrors();
        // eslint-disable-next-line react-hooks/set-state-in-effect
        setClientError(null);

        setProgress(null);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const validateFile = (file: File): string | null => {
        const mime = file.type || 'application/octet-stream';

        if (!allowed.includes(mime)) {
            return `Tipo de archivo no permitido (${mime}). Acepta: PDF, imagen, Word, Excel, texto y email.`;
        }

        if (file.size > maxBytes) {
            return `El archivo supera el tamaño máximo (${maxSizeMb} MB).`;
        }

        return null;
    };

    const acceptFile = (file: File) => {
        const error = validateFile(file);

        if (error) {
            setClientError(error);
            form.setData('file', null);

            return;
        }

        setClientError(null);
        form.setData('file', file);
        setAnalyzeMessage(null);
        setAnalyzeFailed(false);

        // Si el título está vacío, lo prerrellenamos con el nombre del fichero.
        if (!form.data.title.trim()) {
            form.setData('title', stripExtension(file.name));
        }

        // Análisis automático: lanzamos al instante. Si falla, el
        // usuario verá un botón "Reintentar" y podrá rellenar a mano.
        // Pasamos el archivo directamente porque form.data.file todavía
        // no estará sincronizado en este tick.
        void runAnalyzeWithFile(file);
    };

    const runAnalyzeWithFile = async (file: File) => {
        setAnalyzing(true);
        setAnalyzeMessage(null);
        setAnalyzeFailed(false);

        const fd = new globalThis.FormData();
        fd.append('file', file);

        try {
            const { data } = await axios.post(
                `/expedientes/${caseId}/documentos/analizar`,
                fd,
                { headers: { 'Content-Type': 'multipart/form-data' } },
            );

            if (data.ok === false) {
                setAnalyzeMessage(
                    data.message ?? 'No se pudo analizar el archivo.',
                );
                setAnalyzeFailed(true);

                return;
            }

            applyAnalysis(data);
            setAnalyzeMessage(
                'Análisis aplicado. Revisa los campos antes de subir.',
            );
        } catch (err) {
            const message =
                axios.isAxiosError(err) && err.response?.data?.message
                    ? err.response.data.message
                    : 'No se pudo analizar el archivo. Puedes rellenar los campos a mano o reintentar.';
            setAnalyzeMessage(message);
            setAnalyzeFailed(true);
        } finally {
            setAnalyzing(false);
        }
    };

    const applyAnalysis = (data: Record<string, unknown>) => {
        const patch: Partial<FormData> = {};
        const title = typeof data.title === 'string' ? data.title : '';
        const documentType = typeof data.document_type === 'string'
            ? (data.document_type as DocumentType)
            : null;
        const status = typeof data.status === 'string'
            ? (data.status as DocumentStatus)
            : null;
        const documentDate = typeof data.document_date === 'string' ? data.document_date : '';
        const summary = typeof data.summary === 'string' ? data.summary : '';

        if (title && !form.data.title.trim()) {
patch.title = title;
}

        if (documentType && !form.data.document_type) {
patch.document_type = documentType;
}

        if (status && !form.data.status) {
patch.status = status;
}

        if (documentDate && !form.data.document_date) {
patch.document_date = documentDate;
}

        if (summary && !form.data.summary.trim()) {
patch.summary = summary;
}

        (Object.entries(patch) as Array<[keyof FormData, string]>).forEach(
            ([k, v]) => form.setData(k, v),
        );

        if (typeof data.ocr_text === 'string') {
            form.setData('ocr_text', data.ocr_text);
        }

        form.setData(
            'ocr_metadata_json',
            data.metadata ? JSON.stringify(data.metadata) : '',
        );
    };

    const runAnalyze = async () => {
        if (!form.data.file) {
            return;
        }

        await runAnalyzeWithFile(form.data.file);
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
            setClientError('Selecciona un archivo antes de continuar.');

            return;
        }

        if (!form.data.title.trim()) {
            return;
        }

        if (!form.data.document_type) {
            return;
        }

        const payload = {
            title: form.data.title,
            document_type: form.data.document_type,
            status: form.data.status || null,
            document_date: form.data.document_date || null,
            confidentiality_level: form.data.confidentiality_level || null,
            summary: form.data.summary || null,
            // Si el usuario ha pulsó "Analizar", llevamos el texto
            // OCR y la metadata (esta última como JSON string para
            // sobrevivir al multipart/form-data — el backend hace
            // json_decode en el FormRequest).
            ocr_text: form.data.ocr_text || null,
            metadata: form.data.ocr_metadata_json || null,
            file: form.data.file,
        };

        form.transform(() => payload);
        setProgress(0);

        form.post(`/expedientes/${caseId}/documentos`, {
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
            onError: () => {
                setProgress(null);
            },
            onFinish: () => {
                setProgress(null);
            },
        });
    };

    const file = form.data.file;
    const isUploading = form.processing;

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent className="sm:max-w-lg">
                <SheetHeader>
                    <SheetTitle>Subir documento</SheetTitle>
                    <SheetDescription>
                        Adjunta un archivo al expediente. Quedará en disco
                        privado y la descarga se auditará.
                    </SheetDescription>
                </SheetHeader>

                <form
                    onSubmit={submit}
                    className="relative flex flex-1 flex-col gap-4 overflow-y-auto px-4"
                    aria-busy={analyzing}
                >
                    {/* Overlay durante el análisis automático. Bloquea
                        interacciones para evitar que el usuario edite
                        campos que la IA va a sobrescribir en un instante. */}
                    {analyzing && (
                        <div
                            className="absolute inset-0 z-10 flex flex-col items-center justify-center gap-3 bg-background/70 backdrop-blur-sm"
                            role="status"
                            aria-live="polite"
                        >
                            <Spinner className="size-8 text-warning" />
                            <p className="flex items-center gap-1.5 text-sm font-medium">
                                <Sparkles
                                    className="size-4 text-warning"
                                    aria-hidden
                                />
                                Analizando documento con IA…
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Esto suele tardar unos segundos.
                            </p>
                        </div>
                    )}

                    {/* Dropzone / archivo elegido */}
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
                                'flex cursor-pointer flex-col items-center justify-center gap-2 rounded-md border-2 border-dashed px-4 py-10 text-center transition-colors',
                                dragActive
                                    ? 'border-primary bg-primary/5'
                                    : 'border-input bg-muted/30 hover:bg-muted/60',
                            )}
                            aria-label="Zona para soltar archivos. Pulsa para abrir el selector."
                        >
                            <UploadCloud
                                className="size-7 text-muted-foreground"
                                aria-hidden
                            />
                            <p className="text-sm font-medium">
                                Suelta un archivo aquí o haz clic para
                                seleccionar
                            </p>
                            <p className="text-xs text-muted-foreground">
                                PDF, imagen, Word, Excel, TXT o EML. Máx.{' '}
                                {maxSizeMb} MB.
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
                                        {bytesToHuman(file.size)} ·{' '}
                                        {file.type || 'sin tipo'}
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

                    {/* Título */}
                    <div className="grid gap-2">
                        <Label htmlFor="document_title" required>
                            Título
                        </Label>
                        <Input
                            id="document_title"
                            value={form.data.title}
                            onChange={(e) =>
                                form.setData('title', e.target.value)
                            }
                            required
                            maxLength={255}
                            placeholder="Demanda, hoja de encargo…"
                        />
                        <InputError message={form.errors.title} />
                    </div>

                    {/* Tipo */}
                    <DocumentTypeSelect
                        value={form.data.document_type}
                        onChange={(v) => form.setData('document_type', v)}
                        options={options.document_types}
                        required
                    />
                    <InputError message={form.errors.document_type} />

                    <div className="grid grid-cols-2 gap-3">
                        <StatusSelect
                            value={form.data.status}
                            onChange={(v) => form.setData('status', v)}
                            options={options.statuses}
                            error={form.errors.status}
                        />
                        <ConfidentialitySelect
                            value={form.data.confidentiality_level}
                            onChange={(v) =>
                                form.setData('confidentiality_level', v)
                            }
                            options={options.confidentiality_levels}
                            error={form.errors.confidentiality_level}
                        />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="document_date">
                            Fecha del documento
                        </Label>
                        <DatePicker
                            id="document_date"
                            value={form.data.document_date}
                            onChange={(v) => form.setData('document_date', v)}
                            placeholder="Selecciona fecha"
                            disableFuture
                        />
                        <InputError message={form.errors.document_date} />
                    </div>

                    {/* Aviso del análisis IA + reintentar si falla. El
                        spinner que cubre toda la card está justo al
                        principio de este `<form>` cuando `analyzing`. */}
                    <div className="grid gap-2 rounded-md border border-warning/40 bg-warning/5 p-3">
                        <div className="flex items-center justify-between gap-2">
                            <div>
                                <p className="flex items-center gap-1.5 text-sm font-medium">
                                    <Sparkles
                                        className="size-4 text-warning"
                                        aria-hidden
                                    />
                                    Análisis IA
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Se ejecuta automáticamente al adjuntar el
                                    archivo. Rellena título, tipo, estado,
                                    fecha y resumen.
                                </p>
                            </div>
                            {analyzeFailed && form.data.file && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={runAnalyze}
                                    disabled={analyzing}
                                >
                                    <Sparkles
                                        className="mr-2 size-4"
                                        aria-hidden
                                    />
                                    Reintentar
                                </Button>
                            )}
                        </div>
                        {analyzeMessage && (
                            <p
                                className={`text-xs ${
                                    analyzeFailed
                                        ? 'text-destructive'
                                        : 'text-muted-foreground'
                                }`}
                            >
                                {analyzeMessage}
                                {analyzeFailed && (
                                    <>
                                        {' '}
                                        Puedes rellenar los campos a mano y
                                        subir el documento sin análisis.
                                    </>
                                )}
                            </p>
                        )}
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="summary">Resumen del documento</Label>
                        <Textarea
                            id="summary"
                            rows={4}
                            value={form.data.summary}
                            onChange={(e) =>
                                form.setData('summary', e.target.value)
                            }
                            placeholder="Resumen ejecutivo del documento (editable). Si pulsas Analizar, se rellena automáticamente."
                            maxLength={2000}
                        />
                        <InputError message={form.errors.summary} />
                    </div>

                    <Alert>
                        <Lock />
                        <AlertTitle>Almacenamiento privado</AlertTitle>
                        <AlertDescription>
                            El archivo se guarda en disco privado del servidor.
                            La descarga queda registrada en auditoría.
                        </AlertDescription>
                    </Alert>

                    {progress !== null && (
                        <div className="grid gap-1">
                            <Progress value={progress} aria-label="Subiendo" />
                            <p className="text-xs text-muted-foreground">
                                Subiendo… {Math.round(progress)} %
                            </p>
                        </div>
                    )}
                </form>

                <SheetFooter>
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
                        disabled={
                            isUploading ||
                            !form.data.file ||
                            !form.data.title.trim() ||
                            !form.data.document_type
                        }
                    >
                        {isUploading && (
                            <Spinner className="mr-2 size-4" aria-hidden />
                        )}
                        {isUploading ? 'Subiendo…' : 'Subir documento'}
                    </Button>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}

function StatusSelect({
    value,
    onChange,
    options,
    error,
}: {
    value: DocumentStatus | '';
    onChange: (v: DocumentStatus | '') => void;
    options: EnumOption[];
    error?: string;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor="document_status">Estado</Label>
            <Select
                value={value || NONE}
                onValueChange={(v) =>
                    onChange(v === NONE ? '' : (v as DocumentStatus))
                }
            >
                <SelectTrigger id="document_status" className="w-full">
                    <SelectValue placeholder={STATUS_PLACEHOLDER} />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={NONE}>(por defecto)</SelectItem>
                    {options.map((opt) => (
                        <SelectItem key={opt.value} value={opt.value}>
                            {opt.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <InputError message={error} />
        </div>
    );
}

function ConfidentialitySelect({
    value,
    onChange,
    options,
    error,
}: {
    value: ConfidentialityLevel | '';
    onChange: (v: ConfidentialityLevel | '') => void;
    options: EnumOption[];
    error?: string;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor="document_confidentiality">Confidencialidad</Label>
            <Select
                value={value || NONE}
                onValueChange={(v) =>
                    onChange(v === NONE ? '' : (v as ConfidentialityLevel))
                }
            >
                <SelectTrigger id="document_confidentiality" className="w-full">
                    <SelectValue placeholder={CONFIDENTIALITY_PLACEHOLDER} />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={NONE}>
                        (heredar del expediente)
                    </SelectItem>
                    {options.map((opt) => (
                        <SelectItem key={opt.value} value={opt.value}>
                            {opt.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <InputError message={error} />
        </div>
    );
}
