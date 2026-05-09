import { useForm } from '@inertiajs/react';
import { useEffect, useMemo } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import type {
    CommunicationDirection,
    CommunicationOptions,
    CommunicationResource,
    CommunicationType,
    CommunicationVisibility,
} from '@/types/communications';
import type { DocumentSummary } from '@/types/documents';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    caseId: number;
    communication?: CommunicationResource | null;
    options: CommunicationOptions;
    /** Documentos del expediente que pueden adjuntarse. */
    availableDocuments: DocumentSummary[];
};

type CommunicationFormData = {
    type: CommunicationType | '';
    direction: CommunicationDirection | '';
    occurred_at: string;
    subject: string;
    summary: string;
    next_action: string;
    visibility: CommunicationVisibility;
    contact_id: number | null;
    attachments: number[];
};

function nowLocalIso(): string {
    const now = new Date();
    const tzOffset = now.getTimezoneOffset() * 60000;

    return new Date(now.getTime() - tzOffset).toISOString().slice(0, 16);
}

function isoToLocalInput(value: string | null | undefined): string {
    if (!value) {
        return nowLocalIso();
    }

    try {
        const d = new Date(value);
        const tzOffset = d.getTimezoneOffset() * 60000;

        return new Date(d.getTime() - tzOffset).toISOString().slice(0, 16);
    } catch {
        return nowLocalIso();
    }
}

function buildInitial(
    com: CommunicationResource | null | undefined,
): CommunicationFormData {
    if (!com) {
        return {
            type: '',
            direction: '',
            occurred_at: nowLocalIso(),
            subject: '',
            summary: '',
            next_action: '',
            visibility: 'interna',
            contact_id: null,
            attachments: [],
        };
    }

    return {
        type: com.type,
        direction: com.direction,
        occurred_at: isoToLocalInput(com.occurred_at),
        subject: com.subject ?? '',
        summary: com.summary ?? '',
        next_action: com.next_action ?? '',
        visibility: com.visibility,
        contact_id: com.contact?.id ?? null,
        attachments: com.attachments.map((a) => a.id),
    };
}

export function CommunicationForm({
    open,
    onOpenChange,
    caseId,
    communication,
    options,
    availableDocuments,
}: Props) {
    const isEditing = Boolean(communication);

    const form = useForm<CommunicationFormData>(buildInitial(communication));

    useEffect(() => {
        if (open) {
            form.setData(buildInitial(communication));
            form.clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, communication?.id]);

    const visibilityOptions = useMemo(
        () => options.communication_visibilities,
        [options.communication_visibilities],
    );

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        const payload = {
            ...form.data,
            // Para que el backend reciba el ISO completo en su zona.
            occurred_at: form.data.occurred_at
                ? new Date(form.data.occurred_at).toISOString()
                : '',
        };

        form.transform(() => payload);

        const onCleanup = () => {
            onOpenChange(false);
        };

        if (isEditing && communication) {
            form.put(`/comunicaciones/${communication.id}`, {
                preserveScroll: true,
                onSuccess: onCleanup,
            });

            return;
        }

        form.post(`/expedientes/${caseId}/comunicaciones`, {
            preserveScroll: true,
            onSuccess: onCleanup,
        });
    };

    const toggleAttachment = (id: number, checked: boolean) => {
        const current = form.data.attachments;
        const next = checked
            ? Array.from(new Set([...current, id]))
            : current.filter((x) => x !== id);
        form.setData('attachments', next);
    };

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent className="flex w-full flex-col gap-0 overflow-y-auto sm:max-w-xl">
                <SheetHeader>
                    <SheetTitle>
                        {isEditing
                            ? 'Editar comunicación'
                            : 'Nueva comunicación'}
                    </SheetTitle>
                    <SheetDescription>
                        Registra una llamada, email, reunión u otra interacción
                        del expediente.
                    </SheetDescription>
                </SheetHeader>

                <form
                    onSubmit={submit}
                    className="flex flex-1 flex-col gap-4 px-4 py-4"
                >
                    <div className="grid gap-2">
                        <Label htmlFor="com-type">
                            Tipo<span className="ml-1 text-destructive">*</span>
                        </Label>
                        <Select
                            value={form.data.type}
                            onValueChange={(v) =>
                                form.setData('type', v as CommunicationType)
                            }
                        >
                            <SelectTrigger id="com-type">
                                <SelectValue placeholder="Selecciona un tipo" />
                            </SelectTrigger>
                            <SelectContent>
                                {options.communication_types.map((opt) => (
                                    <SelectItem
                                        key={opt.value}
                                        value={opt.value}
                                    >
                                        {opt.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.type} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="com-direction">
                            Dirección
                            <span className="ml-1 text-destructive">*</span>
                        </Label>
                        <Select
                            value={form.data.direction}
                            onValueChange={(v) =>
                                form.setData(
                                    'direction',
                                    v as CommunicationDirection,
                                )
                            }
                        >
                            <SelectTrigger id="com-direction">
                                <SelectValue placeholder="Entrante / saliente / interna" />
                            </SelectTrigger>
                            <SelectContent>
                                {options.communication_directions.map((opt) => (
                                    <SelectItem
                                        key={opt.value}
                                        value={opt.value}
                                    >
                                        {opt.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.direction} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="com-occurred-at">
                            Fecha y hora
                            <span className="ml-1 text-destructive">*</span>
                        </Label>
                        <Input
                            id="com-occurred-at"
                            type="datetime-local"
                            value={form.data.occurred_at}
                            onChange={(e) =>
                                form.setData('occurred_at', e.target.value)
                            }
                        />
                        <InputError message={form.errors.occurred_at} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="com-subject">Asunto</Label>
                        <Input
                            id="com-subject"
                            type="text"
                            maxLength={255}
                            value={form.data.subject}
                            onChange={(e) =>
                                form.setData('subject', e.target.value)
                            }
                        />
                        <InputError message={form.errors.subject} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="com-summary">Resumen</Label>
                        <Textarea
                            id="com-summary"
                            rows={4}
                            maxLength={5000}
                            className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                            value={form.data.summary}
                            onChange={(e) =>
                                form.setData('summary', e.target.value)
                            }
                        />
                        <InputError message={form.errors.summary} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="com-next-action">Próxima acción</Label>
                        <Textarea
                            id="com-next-action"
                            rows={2}
                            maxLength={5000}
                            className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                            value={form.data.next_action}
                            onChange={(e) =>
                                form.setData('next_action', e.target.value)
                            }
                            placeholder="p.ej. preparar contestación antes del 12/05"
                        />
                        <InputError message={form.errors.next_action} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="com-visibility">Visibilidad</Label>
                        <Select
                            value={form.data.visibility}
                            onValueChange={(v) =>
                                form.setData(
                                    'visibility',
                                    v as CommunicationVisibility,
                                )
                            }
                        >
                            <SelectTrigger id="com-visibility">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {visibilityOptions.map((opt) => (
                                    <SelectItem
                                        key={opt.value}
                                        value={opt.value}
                                    >
                                        {opt.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <p className="text-xs text-muted-foreground">
                            Las comunicaciones confidenciales solo son visibles
                            para administración, dirección y el usuario que las
                            registra.
                        </p>
                        <InputError message={form.errors.visibility} />
                    </div>

                    {availableDocuments.length > 0 && (
                        <div className="grid gap-2">
                            <Label>Adjuntos</Label>
                            <div className="max-h-48 space-y-1 overflow-y-auto rounded-md border p-2">
                                {availableDocuments.map((doc) => {
                                    const checked =
                                        form.data.attachments.includes(doc.id);

                                    return (
                                        <label
                                            key={doc.id}
                                            className="flex items-start gap-2 rounded-md p-1 text-xs hover:bg-muted/40"
                                        >
                                            <Checkbox
                                                checked={checked}
                                                onCheckedChange={(v) =>
                                                    toggleAttachment(
                                                        doc.id,
                                                        v === true,
                                                    )
                                                }
                                                aria-label={`Adjuntar ${doc.title}`}
                                            />
                                            <span className="truncate">
                                                {doc.title}
                                            </span>
                                        </label>
                                    );
                                })}
                            </div>
                            <InputError
                                message={
                                    form.errors[
                                        'attachments.0' as keyof typeof form.errors
                                    ] ?? form.errors.attachments
                                }
                            />
                        </div>
                    )}

                    <SheetFooter className="mt-auto flex flex-row-reverse gap-2 border-t pt-4">
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && (
                                <Spinner className="mr-1 size-4" />
                            )}
                            {isEditing ? 'Guardar cambios' : 'Registrar'}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancelar
                        </Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>
    );
}
