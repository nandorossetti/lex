import { Link, useForm } from '@inertiajs/react';
import { Info } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

import { ClientCombobox } from '@/components/cases/ClientCombobox';
import { LegalAreaSelect } from '@/components/cases/LegalAreaSelect';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import type {
    CaseEditResource,
    CaseOptions,
    CasePriority,
    CaseStatus,
    ConfidentialityLevel,
    LegalArea,
} from '@/types/cases';

const NONE = '__none__';

export type CaseFormData = {
    client_id: number | null;
    client_label: string | null;
    title: string;
    subject: string;
    description: string;
    legal_area: LegalArea | '';
    status: CaseStatus | '';
    priority: CasePriority | '';
    confidentiality_level: ConfidentialityLevel | '';
    responsible_user_id: number | null;
    opened_at: string;
    legacy_number: string;
    notes: string;
    /** Solo se rellena si confidentiality_level=especialmente_protegido. */
    access_password: string;
    access_password_confirmation: string;
};

type Props = {
    mode: 'create' | 'edit';
    options: CaseOptions;
    legalCase?: CaseEditResource;
};

function todayIso(): string {
    return new Date().toISOString().slice(0, 10);
}

function buildInitial(legalCase?: CaseEditResource): CaseFormData {
    if (!legalCase) {
        return {
            client_id: null,
            client_label: null,
            title: '',
            subject: '',
            description: '',
            legal_area: '',
            status: '',
            priority: '',
            confidentiality_level: '',
            responsible_user_id: null,
            opened_at: todayIso(),
            legacy_number: '',
            notes: '',
            access_password: '',
            access_password_confirmation: '',
        };
    }

    return {
        client_id: legalCase.client_id ?? legalCase.client?.id ?? null,
        client_label: legalCase.client?.display_name ?? null,
        title: legalCase.title ?? '',
        subject: legalCase.subject ?? '',
        description: legalCase.description ?? '',
        legal_area: legalCase.legal_area,
        status: legalCase.status,
        priority: legalCase.priority,
        confidentiality_level: legalCase.confidentiality_level,
        responsible_user_id: legalCase.responsible_user_id,
        opened_at: legalCase.opened_at ?? todayIso(),
        legacy_number: legalCase.legacy_number ?? '',
        notes: legalCase.notes ?? '',
        access_password: '',
        access_password_confirmation: '',
    };
}

/**
 * Formulario unificado de alta y edición de expedientes.
 *
 * - Mode `create`: POST /expedientes.
 * - Mode `edit`: PUT /expedientes/{id}.
 *
 * Para el responsable se usa un `Input` numérico simple porque el backend
 * actual no expone el listado de usuarios al frontend (lo añadiremos al
 * cerrar Fase 8 / configuración). Mientras tanto, el campo es opcional y
 * el backend valida `exists:users,id`.
 */
export function CaseForm({ mode, options, legalCase }: Props) {
    const initial = useMemo(() => buildInitial(legalCase), [legalCase]);
    const form = useForm<CaseFormData>(initial);

    const [responsibleInput, setResponsibleInput] = useState<string>(
        legalCase?.responsible_user_id
            ? String(legalCase.responsible_user_id)
            : '',
    );

    useEffect(() => {
        const parsed = responsibleInput.trim()
            ? Number(responsibleInput)
            : null;

        if (parsed !== null && Number.isNaN(parsed)) {
            return;
        }

        form.setData('responsible_user_id', parsed);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [responsibleInput]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        const payload = {
            client_id: form.data.client_id,
            title: form.data.title,
            subject: form.data.subject || null,
            description: form.data.description || null,
            legal_area: form.data.legal_area,
            status: form.data.status || null,
            priority: form.data.priority || null,
            confidentiality_level: form.data.confidentiality_level || null,
            responsible_user_id: form.data.responsible_user_id,
            opened_at: form.data.opened_at,
            legacy_number: form.data.legacy_number || null,
            notes: form.data.notes || null,
            access_password: form.data.access_password || null,
            access_password_confirmation:
                form.data.access_password_confirmation || null,
        };

        form.transform(() => payload);

        if (mode === 'create') {
            form.post('/expedientes', { preserveScroll: true });

            return;
        }

        if (legalCase) {
            form.put(`/expedientes/${legalCase.id}`, {
                preserveScroll: true,
            });
        }
    };

    const cancelHref =
        mode === 'edit' && legalCase
            ? `/expedientes/${legalCase.id}`
            : '/expedientes';

    return (
        <form onSubmit={submit} className="space-y-6">
            <Card>
                <CardHeader>
                    <CardTitle>Datos del expediente</CardTitle>
                    <CardDescription>
                        Información esencial para abrir el asunto. Podrás
                        completar partes, procedimiento y documentos después.
                    </CardDescription>
                </CardHeader>
                <CardContent className="grid gap-4 md:grid-cols-2">
                    {mode === 'create' ? (
                        <div className="md:col-span-2">
                            <ClientCombobox
                                value={form.data.client_id}
                                valueLabel={form.data.client_label}
                                onChange={(id, label) => {
                                    form.setData('client_id', id);
                                    form.setData('client_label', label);
                                }}
                                required
                                description="Busca por nombre, razón social o documento (mín. 2 caracteres)."
                            />
                            <InputError message={form.errors.client_id} />
                        </div>
                    ) : (
                        <div className="md:col-span-2">
                            <Label>Cliente</Label>
                            <p className="mt-1 rounded-md border bg-muted/40 px-3 py-2 text-sm">
                                {form.data.client_label ?? 'Cliente sin datos'}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                El cliente principal de un expediente no se
                                modifica desde edición. Si necesitas cambiarlo,
                                crea uno nuevo o contacta con dirección.
                            </p>
                        </div>
                    )}

                    <div className="grid gap-2 md:col-span-2">
                        <Label htmlFor="title" required>
                            Asunto / título
                        </Label>
                        <Input
                            id="title"
                            value={form.data.title}
                            onChange={(e) =>
                                form.setData('title', e.target.value)
                            }
                            required
                            maxLength={255}
                            placeholder="Despido improcedente, divorcio…"
                        />
                        <InputError message={form.errors.title} />
                    </div>

                    <LegalAreaSelect
                        value={form.data.legal_area}
                        onChange={(v) =>
                            form.setData('legal_area', v as LegalArea)
                        }
                        options={options.legal_areas}
                        required
                    />
                    <InputError
                        message={form.errors.legal_area}
                        className="md:col-start-1"
                    />

                    <div className="grid gap-2">
                        <Label htmlFor="opened_at" required>
                            Fecha de apertura
                        </Label>
                        <DatePicker
                            id="opened_at"
                            value={form.data.opened_at}
                            onChange={(v) => form.setData('opened_at', v)}
                            placeholder="Selecciona fecha"
                            disableFuture
                        />
                        <InputError message={form.errors.opened_at} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="status">Estado</Label>
                        <Select
                            value={form.data.status || NONE}
                            onValueChange={(v) =>
                                form.setData(
                                    'status',
                                    v === NONE ? '' : (v as CaseStatus),
                                )
                            }
                        >
                            <SelectTrigger id="status" className="w-full">
                                <SelectValue placeholder="Por defecto: Abierto" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={NONE}>
                                    (por defecto)
                                </SelectItem>
                                {options.statuses.map((opt) => (
                                    <SelectItem
                                        key={opt.value}
                                        value={opt.value}
                                    >
                                        {opt.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.status} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="priority">Prioridad</Label>
                        <Select
                            value={form.data.priority || NONE}
                            onValueChange={(v) =>
                                form.setData(
                                    'priority',
                                    v === NONE ? '' : (v as CasePriority),
                                )
                            }
                        >
                            <SelectTrigger id="priority" className="w-full">
                                <SelectValue placeholder="Normal" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={NONE}>
                                    (por defecto)
                                </SelectItem>
                                {options.priorities.map((opt) => (
                                    <SelectItem
                                        key={opt.value}
                                        value={opt.value}
                                    >
                                        {opt.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.priority} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="confidentiality_level">
                            Confidencialidad
                        </Label>
                        <Select
                            value={form.data.confidentiality_level || NONE}
                            onValueChange={(v) =>
                                form.setData(
                                    'confidentiality_level',
                                    v === NONE
                                        ? ''
                                        : (v as ConfidentialityLevel),
                                )
                            }
                        >
                            <SelectTrigger
                                id="confidentiality_level"
                                className="w-full"
                            >
                                <SelectValue placeholder="Heredar del cliente" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={NONE}>
                                    (heredar del cliente)
                                </SelectItem>
                                {options.confidentiality_levels.map((opt) => (
                                    <SelectItem
                                        key={opt.value}
                                        value={opt.value}
                                    >
                                        {opt.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError
                            message={form.errors.confidentiality_level}
                        />
                    </div>

                    {/* Contraseña de acceso obligatoria si especialmente_protegido.
                        En modo edit, si ya hay password, se permite cambiarla
                        opcionalmente. En create, es required. */}
                    {form.data.confidentiality_level ===
                        'especialmente_protegido' && (
                        <div className="grid gap-2 rounded-md border border-warning/40 bg-warning/10 p-4 md:col-span-2">
                            <p className="text-sm font-medium text-warning">
                                Contraseña de acceso al expediente
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Los expedientes especialmente protegidos (Art. 9
                                RGPD) requieren contraseña para abrirse. Solo
                                quienes la conozcan podrán acceder al
                                expediente, sus documentos y comunicaciones.
                                {mode === 'edit' &&
                                    legalCase?.has_access_password && (
                                        <>
                                            {' '}
                                            <span className="font-medium">
                                                Ya hay una contraseña
                                                establecida; déjalo en blanco
                                                para mantenerla.
                                            </span>
                                        </>
                                    )}
                            </p>
                            <div className="grid gap-3 md:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label
                                        htmlFor="access_password"
                                        required={
                                            mode === 'create' ||
                                            !legalCase?.has_access_password
                                        }
                                    >
                                        Nueva contraseña
                                    </Label>
                                    <Input
                                        id="access_password"
                                        type="password"
                                        autoComplete="new-password"
                                        minLength={8}
                                        value={form.data.access_password}
                                        onChange={(e) =>
                                            form.setData(
                                                'access_password',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Mínimo 8 caracteres"
                                    />
                                    <InputError
                                        message={form.errors.access_password}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label
                                        htmlFor="access_password_confirmation"
                                        required={
                                            mode === 'create' ||
                                            !legalCase?.has_access_password
                                        }
                                    >
                                        Confirma la contraseña
                                    </Label>
                                    <Input
                                        id="access_password_confirmation"
                                        type="password"
                                        autoComplete="new-password"
                                        minLength={8}
                                        value={
                                            form.data
                                                .access_password_confirmation
                                        }
                                        onChange={(e) =>
                                            form.setData(
                                                'access_password_confirmation',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                            </div>
                        </div>
                    )}

                    <div className="grid gap-2">
                        <Label htmlFor="responsible_user_id">
                            Responsable (ID de usuario)
                        </Label>
                        <Input
                            id="responsible_user_id"
                            inputMode="numeric"
                            value={responsibleInput}
                            onChange={(e) =>
                                setResponsibleInput(
                                    e.target.value.replace(/[^0-9]/g, ''),
                                )
                            }
                            placeholder="(opcional)"
                        />
                        <InputError message={form.errors.responsible_user_id} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="legacy_number">
                            Nº expediente legado
                        </Label>
                        <Input
                            id="legacy_number"
                            value={form.data.legacy_number}
                            onChange={(e) =>
                                form.setData('legacy_number', e.target.value)
                            }
                            maxLength={40}
                            placeholder="Número antiguo de carpeta física"
                        />
                        <InputError message={form.errors.legacy_number} />
                    </div>

                    <Alert className="md:col-span-2">
                        <Info />
                        <AlertTitle>Confidencialidad</AlertTitle>
                        <AlertDescription>
                            Si dejas el nivel en blanco, el expediente heredará
                            la confidencialidad por defecto del cliente.
                            Cambiarlo a un nivel distinto requiere el permiso{' '}
                            <code className="rounded bg-muted px-1">
                                cases.viewSensitive
                            </code>
                            .
                        </AlertDescription>
                    </Alert>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Detalle</CardTitle>
                    <CardDescription>
                        Información ampliada visible en la ficha del expediente.
                    </CardDescription>
                </CardHeader>
                <CardContent className="grid gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="subject">Asunto detallado</Label>
                        <Input
                            id="subject"
                            value={form.data.subject}
                            onChange={(e) =>
                                form.setData('subject', e.target.value)
                            }
                            maxLength={255}
                        />
                        <InputError message={form.errors.subject} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="description">Descripción</Label>
                        <Textarea
                            id="description"
                            rows={4}
                            className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                            value={form.data.description}
                            onChange={(e) =>
                                form.setData('description', e.target.value)
                            }
                            maxLength={5000}
                        />
                        <InputError message={form.errors.description} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="case_notes">Notas internas</Label>
                        <Textarea
                            id="case_notes"
                            rows={3}
                            className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                            value={form.data.notes}
                            onChange={(e) =>
                                form.setData('notes', e.target.value)
                            }
                            maxLength={5000}
                        />
                        <InputError message={form.errors.notes} />
                    </div>
                </CardContent>
            </Card>

            <div className="flex items-center justify-end gap-3">
                <Button variant="outline" asChild type="button">
                    <Link href={cancelHref}>Cancelar</Link>
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing && (
                        <Spinner className="mr-2 size-4" aria-hidden />
                    )}
                    {mode === 'create' ? 'Crear expediente' : 'Guardar cambios'}
                </Button>
            </div>
        </form>
    );
}
