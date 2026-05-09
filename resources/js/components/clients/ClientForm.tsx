import { Link, useForm } from '@inertiajs/react';
import { useMemo } from 'react';

import { ClientDuplicateWarning } from '@/components/clients/ClientDuplicateWarning';
import { ClientTypeSelector } from '@/components/clients/ClientTypeSelector';
import InputError from '@/components/input-error';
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
    ClientAddress,
    ClientOptions,
    ClientResource,
    ClientType,
    DuplicateCheckPayload,
} from '@/types/clients';

const NONE = '__none__';

const INDIVIDUAL_TYPES: ClientType[] = ['persona_fisica', 'autonomo'];
const LEGAL_ENTITY_TYPES: ClientType[] = [
    'persona_juridica',
    'comunidad_propietarios',
    'administracion',
];

type AddressForm = {
    street: string;
    postal_code: string;
    city: string;
    province: string;
    country: string;
};

const EMPTY_ADDRESS: AddressForm = {
    street: '',
    postal_code: '',
    city: '',
    province: '',
    country: '',
};

function addressToForm(address: ClientAddress): AddressForm {
    if (!address) {
        return { ...EMPTY_ADDRESS };
    }

    return {
        street: address.street ?? '',
        postal_code: address.postal_code ?? '',
        city: address.city ?? '',
        province: address.province ?? '',
        country: address.country ?? '',
    };
}

/**
 * Devuelve null si todos los campos están vacíos para no enviar `{}` al backend.
 */
function formToAddress(address: AddressForm): AddressForm | null {
    const hasContent = Object.values(address).some(
        (v) => typeof v === 'string' && v.trim().length > 0,
    );

    return hasContent ? address : null;
}

export type ClientFormData = {
    type: ClientType | '';
    name: string;
    surname: string;
    business_name: string;
    document_type: string;
    document_number: string;
    birth_date: string;
    nationality: string;
    marital_status: string;
    profession: string;
    fiscal_address: AddressForm;
    notification_address: AddressForm;
    preferred_contact_channel: string;
    data_protection_notice_delivered_at: string;
    notes: string;
    email: string;
    /** Solo se usa para detección de duplicados; no lo persiste el backend de momento. */
    phone: string;
};

type Props = {
    mode: 'create' | 'edit';
    client?: ClientResource;
    options: ClientOptions;
    /** Si el rol actual no ve campos sensibles (notes/direcciones), ocultamos esa sección. */
    canSeeSensitive?: boolean;
};

function buildInitialData(client?: ClientResource): ClientFormData {
    if (!client) {
        return {
            type: '',
            name: '',
            surname: '',
            business_name: '',
            document_type: '',
            document_number: '',
            birth_date: '',
            nationality: '',
            marital_status: '',
            profession: '',
            fiscal_address: { ...EMPTY_ADDRESS },
            notification_address: { ...EMPTY_ADDRESS },
            preferred_contact_channel: '',
            data_protection_notice_delivered_at: '',
            notes: '',
            email: '',
            phone: '',
        };
    }

    const primaryContact = undefined; // no necesitamos prefil; ver `clients/edit.tsx`

    return {
        type: client.type,
        name: client.name ?? '',
        surname: client.surname ?? '',
        business_name: client.business_name ?? '',
        document_type: client.document_type ?? '',
        document_number: client.document_number ?? '',
        birth_date: client.birth_date ?? '',
        nationality: client.nationality ?? '',
        marital_status: client.marital_status ?? '',
        profession: client.profession ?? '',
        fiscal_address: addressToForm(client.fiscal_address),
        notification_address: addressToForm(client.notification_address),
        preferred_contact_channel: client.preferred_contact_channel ?? '',
        data_protection_notice_delivered_at:
            client.data_protection_notice_delivered_at?.slice(0, 10) ?? '',
        notes: client.notes ?? '',
        email: primaryContact ?? '',
        phone: '',
    };
}

/**
 * Formulario unificado para alta y edición de clientes (Fase 2).
 *
 * - Maneja su propio `useForm` Inertia (no necesita más estado en el padre).
 * - Adapta los campos según el tipo (individual / jurídica / otro).
 * - Llama POST /clientes/comprobar-duplicado vía `<ClientDuplicateWarning>`.
 * - Limpia direcciones vacías antes de enviar para no inflar payload.
 */
export function ClientForm({
    mode,
    client,
    options,
    canSeeSensitive = true,
}: Props) {
    const initial = useMemo(() => buildInitialData(client), [client]);
    const form = useForm<ClientFormData>(initial);

    const isIndividual = INDIVIDUAL_TYPES.includes(
        form.data.type as ClientType,
    );
    const isLegalEntity = LEGAL_ENTITY_TYPES.includes(
        form.data.type as ClientType,
    );

    const setAddressField = (
        scope: 'fiscal_address' | 'notification_address',
        field: keyof AddressForm,
        value: string,
    ) => {
        form.setData(scope, { ...form.data[scope], [field]: value });
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        const transform = (data: ClientFormData) => ({
            ...data,
            fiscal_address: formToAddress(data.fiscal_address),
            notification_address: formToAddress(data.notification_address),
        });

        if (mode === 'create') {
            form.transform(transform);
            form.post('/clientes', {
                preserveScroll: true,
            });
        } else if (client) {
            form.transform(transform);
            form.put(`/clientes/${client.id}`, {
                preserveScroll: true,
            });
        }
    };

    const duplicatePayload: DuplicateCheckPayload = {
        document_type: form.data.document_type || null,
        document_number: form.data.document_number || null,
        email: form.data.email || null,
        phone: form.data.phone || null,
        name: form.data.name || null,
        surname: form.data.surname || null,
        business_name: form.data.business_name || null,
    };

    const cancelHref =
        mode === 'edit' && client ? `/clientes/${client.id}` : '/clientes';

    return (
        <form onSubmit={submit} className="space-y-6">
            {/* Tipo y datos identificativos */}
            <Card>
                <CardHeader>
                    <CardTitle>Datos identificativos</CardTitle>
                    <CardDescription>
                        Define el tipo de cliente y los datos que permitirán
                        identificarlo de forma única.
                    </CardDescription>
                </CardHeader>
                <CardContent className="grid gap-4 md:grid-cols-2">
                    <ClientTypeSelector
                        value={form.data.type}
                        onChange={(v) => form.setData('type', v)}
                        options={options.types}
                        required
                    />
                    <InputError
                        message={form.errors.type}
                        className="md:col-start-1"
                    />

                    {isIndividual && (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">
                                    Nombre
                                    <span className="ml-1 text-destructive">
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="name"
                                    value={form.data.name}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                    autoComplete="given-name"
                                    required
                                />
                                <InputError message={form.errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="surname">
                                    Apellidos
                                    <span className="ml-1 text-destructive">
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="surname"
                                    value={form.data.surname}
                                    onChange={(e) =>
                                        form.setData('surname', e.target.value)
                                    }
                                    autoComplete="family-name"
                                    required
                                />
                                <InputError message={form.errors.surname} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="birth_date">
                                    Fecha de nacimiento
                                </Label>
                                <DatePicker
                                    id="birth_date"
                                    value={form.data.birth_date}
                                    onChange={(v) =>
                                        form.setData('birth_date', v)
                                    }
                                    placeholder="Selecciona fecha"
                                    disableFuture
                                />
                                <InputError message={form.errors.birth_date} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="nationality">
                                    Nacionalidad
                                </Label>
                                <Input
                                    id="nationality"
                                    value={form.data.nationality}
                                    onChange={(e) =>
                                        form.setData(
                                            'nationality',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError message={form.errors.nationality} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="marital_status">
                                    Estado civil
                                </Label>
                                <Input
                                    id="marital_status"
                                    value={form.data.marital_status}
                                    onChange={(e) =>
                                        form.setData(
                                            'marital_status',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={form.errors.marital_status}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="profession">Profesión</Label>
                                <Input
                                    id="profession"
                                    value={form.data.profession}
                                    onChange={(e) =>
                                        form.setData(
                                            'profession',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError message={form.errors.profession} />
                            </div>
                        </>
                    )}

                    {isLegalEntity && (
                        <div className="grid gap-2 md:col-span-2">
                            <Label htmlFor="business_name">
                                Razón social
                                <span className="ml-1 text-destructive">*</span>
                            </Label>
                            <Input
                                id="business_name"
                                value={form.data.business_name}
                                onChange={(e) =>
                                    form.setData(
                                        'business_name',
                                        e.target.value,
                                    )
                                }
                                required
                            />
                            <InputError message={form.errors.business_name} />
                        </div>
                    )}

                    <div className="grid gap-2">
                        <Label htmlFor="document_type">Tipo de documento</Label>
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
                                <SelectValue placeholder="(sin especificar)" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={NONE}>
                                    (sin especificar)
                                </SelectItem>
                                {options.document_types.map((opt) => (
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
                        <Label htmlFor="document_number">
                            Número de documento
                        </Label>
                        <Input
                            id="document_number"
                            value={form.data.document_number}
                            onChange={(e) =>
                                form.setData(
                                    'document_number',
                                    e.target.value.toUpperCase(),
                                )
                            }
                            placeholder="12345678Z"
                            autoComplete="off"
                            spellCheck={false}
                        />
                        <InputError message={form.errors.document_number} />
                    </div>

                    <div className="md:col-span-2">
                        <ClientDuplicateWarning
                            payload={duplicatePayload}
                            excludeClientId={client?.id}
                        />
                    </div>
                </CardContent>
            </Card>

            {/* Contacto */}
            <Card>
                <CardHeader>
                    <CardTitle>Contacto</CardTitle>
                    <CardDescription>
                        Email y teléfono principales del cliente, y canal
                        preferente de comunicación.
                    </CardDescription>
                </CardHeader>
                <CardContent className="grid gap-4 md:grid-cols-2">
                    <div className="grid gap-2">
                        <Label htmlFor="email">Email</Label>
                        <Input
                            id="email"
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
                        <Label htmlFor="phone">Teléfono</Label>
                        <Input
                            id="phone"
                            type="tel"
                            value={form.data.phone}
                            onChange={(e) =>
                                form.setData('phone', e.target.value)
                            }
                            autoComplete="tel"
                            placeholder="600123456"
                        />
                        <p className="text-xs text-muted-foreground">
                            Se utiliza también para detectar duplicados antes de
                            crear el cliente.
                        </p>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="preferred_contact_channel">
                            Canal preferente
                        </Label>
                        <Select
                            value={form.data.preferred_contact_channel || NONE}
                            onValueChange={(v) =>
                                form.setData(
                                    'preferred_contact_channel',
                                    v === NONE ? '' : v,
                                )
                            }
                        >
                            <SelectTrigger
                                id="preferred_contact_channel"
                                className="w-full"
                            >
                                <SelectValue placeholder="(sin preferencia)" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={NONE}>
                                    (sin preferencia)
                                </SelectItem>
                                {options.contact_channels.map((opt) => (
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
                            message={form.errors.preferred_contact_channel}
                        />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="data_protection_notice_delivered_at">
                            Cláusula RGPD entregada el
                        </Label>
                        <DatePicker
                            id="data_protection_notice_delivered_at"
                            value={
                                form.data.data_protection_notice_delivered_at
                            }
                            onChange={(v) =>
                                form.setData(
                                    'data_protection_notice_delivered_at',
                                    v,
                                )
                            }
                            placeholder="Fecha de entrega"
                            disableFuture
                        />
                        <InputError
                            message={
                                form.errors.data_protection_notice_delivered_at
                            }
                        />
                    </div>
                </CardContent>
            </Card>

            {/* Direcciones (sensible) */}
            {canSeeSensitive && (
                <Card>
                    <CardHeader>
                        <CardTitle>Direcciones</CardTitle>
                        <CardDescription>
                            Dirección fiscal y, si difiere, dirección de
                            notificaciones.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-6">
                        <AddressFieldset
                            legend="Dirección fiscal"
                            scope="fiscal_address"
                            value={form.data.fiscal_address}
                            onChange={setAddressField}
                        />
                        <AddressFieldset
                            legend="Dirección de notificaciones"
                            scope="notification_address"
                            value={form.data.notification_address}
                            onChange={setAddressField}
                        />
                    </CardContent>
                </Card>
            )}

            {/* Notas internas (sensible) */}
            {canSeeSensitive && (
                <Card>
                    <CardHeader>
                        <CardTitle>Notas internas</CardTitle>
                        <CardDescription>
                            Solo visibles para usuarios con permiso de edición.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="grid gap-2">
                            <Label htmlFor="notes">Notas</Label>
                            <Textarea
                                id="notes"
                                rows={5}
                                className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-input/30"
                                value={form.data.notes}
                                onChange={(e) =>
                                    form.setData('notes', e.target.value)
                                }
                            />
                            <InputError message={form.errors.notes} />
                        </div>
                    </CardContent>
                </Card>
            )}

            <div className="flex items-center justify-end gap-3">
                <Button variant="outline" asChild type="button">
                    <Link href={cancelHref}>Cancelar</Link>
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing && (
                        <Spinner className="mr-2 size-4" aria-hidden />
                    )}
                    {mode === 'create' ? 'Crear cliente' : 'Guardar cambios'}
                </Button>
            </div>
        </form>
    );
}

type AddressFieldsetProps = {
    legend: string;
    scope: 'fiscal_address' | 'notification_address';
    value: AddressForm;
    onChange: (
        scope: 'fiscal_address' | 'notification_address',
        field: keyof AddressForm,
        value: string,
    ) => void;
};

function AddressFieldset({
    legend,
    scope,
    value,
    onChange,
}: AddressFieldsetProps) {
    return (
        <fieldset className="grid gap-3 rounded-md border p-4 md:grid-cols-2">
            <legend className="px-1 text-sm font-medium">{legend}</legend>

            <div className="grid gap-2 md:col-span-2">
                <Label htmlFor={`${scope}-street`}>Calle y número</Label>
                <Input
                    id={`${scope}-street`}
                    value={value.street}
                    onChange={(e) => onChange(scope, 'street', e.target.value)}
                />
            </div>
            <div className="grid gap-2">
                <Label htmlFor={`${scope}-postal_code`}>Código postal</Label>
                <Input
                    id={`${scope}-postal_code`}
                    value={value.postal_code}
                    onChange={(e) =>
                        onChange(scope, 'postal_code', e.target.value)
                    }
                    inputMode="numeric"
                    maxLength={10}
                />
            </div>
            <div className="grid gap-2">
                <Label htmlFor={`${scope}-city`}>Municipio</Label>
                <Input
                    id={`${scope}-city`}
                    value={value.city}
                    onChange={(e) => onChange(scope, 'city', e.target.value)}
                />
            </div>
            <div className="grid gap-2">
                <Label htmlFor={`${scope}-province`}>Provincia</Label>
                <Input
                    id={`${scope}-province`}
                    value={value.province}
                    onChange={(e) =>
                        onChange(scope, 'province', e.target.value)
                    }
                />
            </div>
            <div className="grid gap-2">
                <Label htmlFor={`${scope}-country`}>País</Label>
                <Input
                    id={`${scope}-country`}
                    value={value.country}
                    onChange={(e) => onChange(scope, 'country', e.target.value)}
                />
            </div>
        </fieldset>
    );
}
