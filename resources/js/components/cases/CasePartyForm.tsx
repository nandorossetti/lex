import { useForm } from '@inertiajs/react';
import { useEffect, useMemo } from 'react';

import { ClientCombobox } from '@/components/cases/ClientCombobox';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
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
import type { CasePartyResource, PartyRole } from '@/types/cases';
import type { EnumOption } from '@/types/clients';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    caseId: number;
    party?: CasePartyResource | null;
    /** Lista de partes existentes para el selector "Representado por". */
    existingParties: CasePartyResource[];
    roleOptions: EnumOption[];
    onSuccess?: () => void;
};

const NONE = '__none__';

const DOCUMENT_TYPES: EnumOption[] = [
    { value: 'dni', label: 'DNI' },
    { value: 'nie', label: 'NIE' },
    { value: 'nif', label: 'NIF' },
    { value: 'cif', label: 'CIF' },
    { value: 'pasaporte', label: 'Pasaporte' },
    { value: 'otro', label: 'Otro' },
];

type PartyFormData = {
    party_type: PartyRole | '';
    name: string;
    client_id: number | null;
    contact_id: number | null;
    represented_party_id: number | null;
    document_type: string;
    document_number: string;
    phone: string;
    email: string;
    address: string;
    notes: string;
    /** Solo se usa en UI para mostrar el cliente preseleccionado. */
    client_label?: string | null;
};

function buildInitial(
    party: CasePartyResource | null | undefined,
): PartyFormData {
    if (!party) {
        return {
            party_type: '',
            name: '',
            client_id: null,
            contact_id: null,
            represented_party_id: null,
            document_type: '',
            document_number: '',
            phone: '',
            email: '',
            address: '',
            notes: '',
            client_label: null,
        };
    }

    return {
        party_type: party.party_type,
        name: party.name,
        client_id: party.client_id,
        contact_id: party.contact_id,
        represented_party_id: party.represented_party_id,
        document_type: party.document_type ?? '',
        document_number: party.document_number ?? '',
        phone: party.phone ?? '',
        email: party.email ?? '',
        address: party.address ?? '',
        notes: '',
        client_label: party.client_id ? party.name : null,
    };
}

/**
 * Formulario en Sheet lateral para alta/edición de una parte de un expediente.
 *
 * - Si `party_type === 'cliente'`, sustituimos el campo `name` libre por un
 *   ClientCombobox que rellena automáticamente cliente y nombre.
 * - El `represented_party_id` excluye la propia parte para evitar self-loop.
 */
export function CasePartyForm({
    open,
    onOpenChange,
    caseId,
    party,
    existingParties,
    roleOptions,
    onSuccess,
}: Props) {
    const initial = useMemo(() => buildInitial(party), [party]);
    const form = useForm<PartyFormData>(initial);

    useEffect(() => {
        if (open) {
            form.setData(buildInitial(party));
            form.clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, party]);

    const isClientRole = form.data.party_type === 'cliente';

    const candidateRepresented = existingParties.filter(
        (p) => p.id !== (party?.id ?? -1),
    );

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        const payload = {
            party_type: form.data.party_type,
            name: form.data.name,
            client_id: form.data.client_id,
            contact_id: form.data.contact_id,
            represented_party_id: form.data.represented_party_id,
            document_type: form.data.document_type || null,
            document_number: form.data.document_number || null,
            phone: form.data.phone || null,
            email: form.data.email || null,
            address: form.data.address || null,
            notes: form.data.notes || null,
        };

        form.transform(() => payload);

        const onCleanup = () => {
            onSuccess?.();
            onOpenChange(false);
        };

        if (party) {
            form.put(`/expedientes/${caseId}/partes/${party.id}`, {
                preserveScroll: true,
                onSuccess: onCleanup,
            });

            return;
        }

        form.post(`/expedientes/${caseId}/partes`, {
            preserveScroll: true,
            onSuccess: onCleanup,
        });
    };

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent className="sm:max-w-lg">
                <SheetHeader>
                    <SheetTitle>
                        {party ? 'Editar parte' : 'Añadir parte'}
                    </SheetTitle>
                    <SheetDescription>
                        Personas, profesionales y entidades relacionadas con el
                        expediente.
                    </SheetDescription>
                </SheetHeader>

                <form
                    onSubmit={submit}
                    className="flex flex-1 flex-col gap-4 overflow-y-auto px-4"
                >
                    <div className="grid gap-2">
                        <Label htmlFor="party_type">
                            Rol
                            <span className="ml-1 text-destructive">*</span>
                        </Label>
                        <Select
                            value={form.data.party_type || undefined}
                            onValueChange={(v) =>
                                form.setData('party_type', v as PartyRole)
                            }
                        >
                            <SelectTrigger
                                id="party_type"
                                className="w-full"
                                aria-required
                            >
                                <SelectValue placeholder="Selecciona un rol" />
                            </SelectTrigger>
                            <SelectContent>
                                {roleOptions.map((opt) => (
                                    <SelectItem
                                        key={opt.value}
                                        value={opt.value}
                                    >
                                        {opt.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.party_type} />
                    </div>

                    {isClientRole ? (
                        <ClientCombobox
                            label="Cliente"
                            value={form.data.client_id}
                            valueLabel={form.data.client_label}
                            onChange={(id, label) => {
                                form.setData('client_id', id);
                                form.setData('client_label', label);

                                if (label) {
                                    form.setData('name', label);
                                }
                            }}
                            required
                            description="Solo puede haber un cliente por expediente."
                        />
                    ) : (
                        <div className="grid gap-2">
                            <Label htmlFor="party_name">
                                Nombre / Razón social
                                <span className="ml-1 text-destructive">*</span>
                            </Label>
                            <Input
                                id="party_name"
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData('name', e.target.value)
                                }
                                required
                            />
                            <InputError message={form.errors.name} />
                        </div>
                    )}

                    <div className="grid gap-2">
                        <Label htmlFor="represented_party_id">
                            Representa a
                        </Label>
                        <Select
                            value={
                                form.data.represented_party_id !== null
                                    ? String(form.data.represented_party_id)
                                    : NONE
                            }
                            onValueChange={(v) =>
                                form.setData(
                                    'represented_party_id',
                                    v === NONE ? null : Number(v),
                                )
                            }
                            disabled={candidateRepresented.length === 0}
                        >
                            <SelectTrigger
                                id="represented_party_id"
                                className="w-full"
                            >
                                <SelectValue placeholder="(no representa a nadie)" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={NONE}>
                                    (no representa a nadie)
                                </SelectItem>
                                {candidateRepresented.map((p) => (
                                    <SelectItem key={p.id} value={String(p.id)}>
                                        {p.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError
                            message={form.errors.represented_party_id}
                        />
                    </div>

                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="document_type">Documento</Label>
                            <Select
                                value={form.data.document_type || NONE}
                                onValueChange={(v) =>
                                    form.setData(
                                        'document_type',
                                        v === NONE ? '' : v,
                                    )
                                }
                            >
                                <SelectTrigger
                                    id="document_type"
                                    className="w-full"
                                >
                                    <SelectValue placeholder="(ninguno)" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={NONE}>
                                        (ninguno)
                                    </SelectItem>
                                    {DOCUMENT_TYPES.map((opt) => (
                                        <SelectItem
                                            key={opt.value}
                                            value={opt.value}
                                        >
                                            {opt.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.document_type} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="document_number">Número</Label>
                            <Input
                                id="document_number"
                                value={form.data.document_number}
                                onChange={(e) =>
                                    form.setData(
                                        'document_number',
                                        e.target.value.toUpperCase(),
                                    )
                                }
                                spellCheck={false}
                                autoComplete="off"
                            />
                            <InputError message={form.errors.document_number} />
                        </div>
                    </div>

                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="party_email">Email</Label>
                            <Input
                                id="party_email"
                                type="email"
                                value={form.data.email}
                                onChange={(e) =>
                                    form.setData('email', e.target.value)
                                }
                                autoComplete="email"
                            />
                            <InputError message={form.errors.email} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="party_phone">Teléfono</Label>
                            <Input
                                id="party_phone"
                                type="tel"
                                value={form.data.phone}
                                onChange={(e) =>
                                    form.setData('phone', e.target.value)
                                }
                                autoComplete="tel"
                            />
                            <InputError message={form.errors.phone} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="party_address">Dirección</Label>
                        <Input
                            id="party_address"
                            value={form.data.address}
                            onChange={(e) =>
                                form.setData('address', e.target.value)
                            }
                        />
                        <InputError message={form.errors.address} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="party_notes">Notas internas</Label>
                        <Textarea
                            id="party_notes"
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
                        disabled={form.processing}
                    >
                        {form.processing && (
                            <Spinner className="mr-2 size-4" aria-hidden />
                        )}
                        {party ? 'Guardar cambios' : 'Añadir parte'}
                    </Button>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}
