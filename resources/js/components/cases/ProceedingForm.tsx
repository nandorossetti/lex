import { useForm } from '@inertiajs/react';
import { useEffect, useMemo } from 'react';

import { CourtCombobox } from '@/components/cases/CourtCombobox';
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
import type {
    Jurisdiction,
    ProceedingPhase,
    ProceedingResource,
} from '@/types/cases';
import type { EnumOption } from '@/types/clients';

const NONE = '__none__';

type ProceedingFormData = {
    court_id: number | null;
    court_label: string | null;
    jurisdiction: Jurisdiction | '';
    procedure_type: string;
    procedure_number: string;
    diligences_number: string;
    autos_number: string;
    phase: ProceedingPhase | '';
    status: string;
    admission_date: string;
    trial_date: string;
    judgment_date: string;
    judgment_result: string;
    appeal_deadline: string;
    apud_acta_required: boolean;
    apud_acta_status: string;
    notes: string;
};

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    caseId: number;
    proceeding?: ProceedingResource | null;
    jurisdictionOptions: EnumOption[];
    phaseOptions: EnumOption[];
    onSuccess?: () => void;
};

function buildInitial(
    proceeding: ProceedingResource | null | undefined,
): ProceedingFormData {
    if (!proceeding) {
        return {
            court_id: null,
            court_label: null,
            jurisdiction: '',
            procedure_type: '',
            procedure_number: '',
            diligences_number: '',
            autos_number: '',
            phase: '',
            status: '',
            admission_date: '',
            trial_date: '',
            judgment_date: '',
            judgment_result: '',
            appeal_deadline: '',
            apud_acta_required: false,
            apud_acta_status: '',
            notes: '',
        };
    }

    return {
        court_id: proceeding.court?.id ?? null,
        court_label: proceeding.court?.name ?? null,
        jurisdiction: proceeding.jurisdiction ?? '',
        procedure_type: proceeding.procedure_type ?? '',
        procedure_number: proceeding.procedure_number ?? '',
        diligences_number: proceeding.diligences_number ?? '',
        autos_number: proceeding.autos_number ?? '',
        phase: proceeding.phase ?? '',
        status: proceeding.status ?? '',
        admission_date: proceeding.admission_date ?? '',
        trial_date: proceeding.trial_date ?? '',
        judgment_date: proceeding.judgment_date ?? '',
        judgment_result: proceeding.judgment_result ?? '',
        appeal_deadline: proceeding.appeal_deadline ?? '',
        apud_acta_required: proceeding.apud_acta_required,
        apud_acta_status: proceeding.apud_acta_status ?? '',
        notes: proceeding.notes ?? '',
    };
}

/**
 * Validación cliente: garantizamos orden cronológico antes de enviar.
 * El backend repite la validación con messages en español.
 */
function validateDates(data: ProceedingFormData): string | null {
    const { admission_date, trial_date, judgment_date } = data;

    if (admission_date && trial_date && trial_date < admission_date) {
        return 'La fecha de juicio no puede ser anterior a la fecha de admisión.';
    }

    if (trial_date && judgment_date && judgment_date < trial_date) {
        return 'La fecha de sentencia no puede ser anterior a la fecha de juicio.';
    }

    return null;
}

export function ProceedingForm({
    open,
    onOpenChange,
    caseId,
    proceeding,
    jurisdictionOptions,
    phaseOptions,
    onSuccess,
}: Props) {
    const initial = useMemo(() => buildInitial(proceeding), [proceeding]);
    const form = useForm<ProceedingFormData>(initial);

    useEffect(() => {
        if (open) {
            form.setData(buildInitial(proceeding));
            form.clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, proceeding]);

    const dateError = validateDates(form.data);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        if (dateError !== null) {
            return;
        }

        const payload = {
            court_id: form.data.court_id,
            jurisdiction: form.data.jurisdiction || null,
            procedure_type: form.data.procedure_type || null,
            procedure_number: form.data.procedure_number || null,
            diligences_number: form.data.diligences_number || null,
            autos_number: form.data.autos_number || null,
            phase: form.data.phase || null,
            status: form.data.status || null,
            admission_date: form.data.admission_date || null,
            trial_date: form.data.trial_date || null,
            judgment_date: form.data.judgment_date || null,
            judgment_result: form.data.judgment_result || null,
            appeal_deadline: form.data.appeal_deadline || null,
            apud_acta_required: form.data.apud_acta_required,
            apud_acta_status: form.data.apud_acta_status || null,
            notes: form.data.notes || null,
        };

        form.transform(() => payload);

        const onCleanup = () => {
            onSuccess?.();
            onOpenChange(false);
        };

        if (proceeding) {
            form.put(`/procedimientos/${proceeding.id}`, {
                preserveScroll: true,
                onSuccess: onCleanup,
            });

            return;
        }

        form.post(`/expedientes/${caseId}/procedimientos`, {
            preserveScroll: true,
            onSuccess: onCleanup,
        });
    };

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent className="sm:max-w-xl">
                <SheetHeader>
                    <SheetTitle>
                        {proceeding
                            ? 'Editar procedimiento'
                            : 'Nuevo procedimiento'}
                    </SheetTitle>
                    <SheetDescription>
                        Datos judiciales: juzgado, números, fechas y resultado.
                    </SheetDescription>
                </SheetHeader>

                <form
                    onSubmit={submit}
                    className="flex flex-1 flex-col gap-4 overflow-y-auto px-4"
                >
                    <CourtCombobox
                        value={form.data.court_id}
                        valueLabel={form.data.court_label}
                        onChange={(id, label) => {
                            form.setData('court_id', id);
                            form.setData('court_label', label);
                        }}
                        required
                    />
                    <InputError message={form.errors.court_id} />

                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="jurisdiction">Jurisdicción</Label>
                            <Select
                                value={form.data.jurisdiction || NONE}
                                onValueChange={(v) =>
                                    form.setData(
                                        'jurisdiction',
                                        v === NONE ? '' : (v as Jurisdiction),
                                    )
                                }
                            >
                                <SelectTrigger
                                    id="jurisdiction"
                                    className="w-full"
                                >
                                    <SelectValue placeholder="(sin especificar)" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={NONE}>
                                        (sin especificar)
                                    </SelectItem>
                                    {jurisdictionOptions.map((opt) => (
                                        <SelectItem
                                            key={opt.value}
                                            value={opt.value}
                                        >
                                            {opt.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.jurisdiction} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="phase">Fase procesal</Label>
                            <Select
                                value={form.data.phase || NONE}
                                onValueChange={(v) =>
                                    form.setData(
                                        'phase',
                                        v === NONE
                                            ? ''
                                            : (v as ProceedingPhase),
                                    )
                                }
                            >
                                <SelectTrigger id="phase" className="w-full">
                                    <SelectValue placeholder="(sin especificar)" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={NONE}>
                                        (sin especificar)
                                    </SelectItem>
                                    {phaseOptions.map((opt) => (
                                        <SelectItem
                                            key={opt.value}
                                            value={opt.value}
                                        >
                                            {opt.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.phase} />
                        </div>
                    </div>

                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="procedure_type">
                                Tipo de procedimiento
                            </Label>
                            <Input
                                id="procedure_type"
                                value={form.data.procedure_type}
                                onChange={(e) =>
                                    form.setData(
                                        'procedure_type',
                                        e.target.value,
                                    )
                                }
                                placeholder="Ordinario, Verbal…"
                            />
                            <InputError message={form.errors.procedure_type} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="status">Estado</Label>
                            <Input
                                id="status"
                                value={form.data.status}
                                onChange={(e) =>
                                    form.setData('status', e.target.value)
                                }
                            />
                            <InputError message={form.errors.status} />
                        </div>
                    </div>

                    <div className="grid grid-cols-3 gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="procedure_number">
                                Nº procedimiento
                            </Label>
                            <Input
                                id="procedure_number"
                                value={form.data.procedure_number}
                                onChange={(e) =>
                                    form.setData(
                                        'procedure_number',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={form.errors.procedure_number}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="autos_number">Nº autos</Label>
                            <Input
                                id="autos_number"
                                value={form.data.autos_number}
                                onChange={(e) =>
                                    form.setData('autos_number', e.target.value)
                                }
                            />
                            <InputError message={form.errors.autos_number} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="diligences_number">
                                Nº diligencias
                            </Label>
                            <Input
                                id="diligences_number"
                                value={form.data.diligences_number}
                                onChange={(e) =>
                                    form.setData(
                                        'diligences_number',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={form.errors.diligences_number}
                            />
                        </div>
                    </div>

                    <div className="grid grid-cols-3 gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="admission_date">
                                Fecha admisión
                            </Label>
                            <Input
                                id="admission_date"
                                type="date"
                                value={form.data.admission_date}
                                onChange={(e) =>
                                    form.setData(
                                        'admission_date',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.admission_date} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="trial_date">Fecha juicio</Label>
                            <Input
                                id="trial_date"
                                type="date"
                                value={form.data.trial_date}
                                onChange={(e) =>
                                    form.setData('trial_date', e.target.value)
                                }
                            />
                            <InputError message={form.errors.trial_date} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="judgment_date">
                                Fecha sentencia
                            </Label>
                            <Input
                                id="judgment_date"
                                type="date"
                                value={form.data.judgment_date}
                                onChange={(e) =>
                                    form.setData(
                                        'judgment_date',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.judgment_date} />
                        </div>
                    </div>

                    {dateError && (
                        <p className="text-sm text-red-600 dark:text-red-400">
                            {dateError}
                        </p>
                    )}

                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="judgment_result">
                                Resultado sentencia
                            </Label>
                            <Input
                                id="judgment_result"
                                value={form.data.judgment_result}
                                onChange={(e) =>
                                    form.setData(
                                        'judgment_result',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.judgment_result} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="appeal_deadline">
                                Plazo recurso
                            </Label>
                            <Input
                                id="appeal_deadline"
                                type="date"
                                value={form.data.appeal_deadline}
                                onChange={(e) =>
                                    form.setData(
                                        'appeal_deadline',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.appeal_deadline} />
                        </div>
                    </div>

                    <fieldset className="grid gap-3 rounded-md border p-4">
                        <legend className="px-1 text-sm font-medium">
                            Apud acta
                        </legend>
                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="apud_acta_required"
                                checked={form.data.apud_acta_required}
                                onCheckedChange={(v) =>
                                    form.setData(
                                        'apud_acta_required',
                                        Boolean(v),
                                    )
                                }
                            />
                            <Label
                                htmlFor="apud_acta_required"
                                className="font-normal"
                            >
                                Apud acta requerido
                            </Label>
                        </div>
                        {form.data.apud_acta_required && (
                            <div className="grid gap-2">
                                <Label htmlFor="apud_acta_status">
                                    Estado apud acta
                                </Label>
                                <Input
                                    id="apud_acta_status"
                                    value={form.data.apud_acta_status}
                                    onChange={(e) =>
                                        form.setData(
                                            'apud_acta_status',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="pendiente, firmado…"
                                />
                                <InputError
                                    message={form.errors.apud_acta_status}
                                />
                            </div>
                        )}
                    </fieldset>

                    <div className="grid gap-2">
                        <Label htmlFor="proceeding_notes">Observaciones</Label>
                        <textarea
                            id="proceeding_notes"
                            rows={3}
                            className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                            value={form.data.notes}
                            onChange={(e) =>
                                form.setData('notes', e.target.value)
                            }
                        />
                        <InputError message={form.errors.notes} />
                    </div>
                </form>

                <SheetFooter>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="button"
                        onClick={submit}
                        disabled={form.processing || dateError !== null}
                    >
                        {form.processing && (
                            <Spinner className="mr-2 size-4" aria-hidden />
                        )}
                        {proceeding ? 'Guardar cambios' : 'Crear procedimiento'}
                    </Button>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}
