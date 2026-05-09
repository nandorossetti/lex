import { Head, Link, router, useForm } from '@inertiajs/react';
import { Building2, Pencil, Plus, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { PermissionGate } from '@/components/permission-gate';
import { Badge } from '@/components/ui/badge';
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
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import type { CourtListRow, CourtResource, Jurisdiction } from '@/types/cases';
import type { EnumOption } from '@/types/clients';

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

/**
 * Forma plana del paginator de Laravel (Courts/IndexController). A diferencia
 * de Cases, este controller envía el paginator directamente sin reestructurar
 * en {data, meta, links}. Inertia serializa todos los campos al primer nivel.
 */
type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
};

type Filters = {
    q: string;
};

type CourtsOptions = {
    jurisdictions: EnumOption[];
};

type Props = {
    courts: Paginated<CourtListRow>;
    filters: Filters;
    options: CourtsOptions;
    permissions: { canCreate: boolean };
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Juzgados', href: '/juzgados' },
];

const ALL = '__all__';

type CourtFormData = {
    name: string;
    type: string;
    jurisdiction: Jurisdiction | '';
    city: string;
    judicial_district: string;
    address: string;
    phone: string;
    email: string;
    notes: string;
};

function buildInitial(court?: CourtResource | null): CourtFormData {
    if (!court) {
        return {
            name: '',
            type: '',
            jurisdiction: '',
            city: '',
            judicial_district: '',
            address: '',
            phone: '',
            email: '',
            notes: '',
        };
    }

    return {
        name: court.name ?? '',
        type: court.type ?? '',
        jurisdiction: court.jurisdiction ?? '',
        city: court.city ?? '',
        judicial_district: court.judicial_district ?? '',
        address: court.address ?? '',
        phone: court.phone ?? '',
        email: court.email ?? '',
        notes: court.notes ?? '',
    };
}

export default function CourtsIndex({
    courts,
    filters,
    options,
    permissions,
}: Props) {
    const [q, setQ] = useState(filters.q ?? '');
    const [jurisdiction, setJurisdiction] = useState<string>('');

    const [sheetOpen, setSheetOpen] = useState(false);
    const [editing, setEditing] = useState<CourtResource | null>(null);
    const isMounted = useRef(false);

    useEffect(() => {
        if (!isMounted.current) {
            isMounted.current = true;

            return;
        }

        const handle = window.setTimeout(() => {
            router.get(
                '/juzgados',
                {
                    q: q || undefined,
                    jurisdiction: jurisdiction || undefined,
                },
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                    only: ['courts', 'filters'],
                },
            );
        }, 400);

        return () => {
            window.clearTimeout(handle);
        };
    }, [q, jurisdiction]);

    const openCreate = () => {
        setEditing(null);
        setSheetOpen(true);
    };

    const openEdit = (court: CourtListRow) => {
        // Promovemos la fila a "resource" rellenando con lo que tengamos.
        setEditing({
            ...court,
            address: null,
            phone: null,
            email: null,
            notes: null,
        });
        setSheetOpen(true);
    };

    const filteredCourts =
        jurisdiction === ''
            ? courts.data
            : courts.data.filter((c) => c.jurisdiction === jurisdiction);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Juzgados" />

            <div className="flex flex-col gap-6 p-3 lg:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title="Juzgados"
                        description="Catálogo de juzgados y tribunales utilizados por el despacho."
                    />
                    {permissions.canCreate && (
                        <PermissionGate
                            roleAny={[
                                'admin',
                                'direccion',
                                'administrativo',
                                'abogado',
                            ]}
                        >
                            <Button onClick={openCreate}>
                                <Plus className="mr-2 h-4 w-4" />
                                Nuevo juzgado
                            </Button>
                        </PermissionGate>
                    )}
                </div>

                {/* Filtros */}
                <div className="grid gap-3 md:grid-cols-[1fr_240px]">
                    <div className="relative">
                        <Search
                            className="absolute top-1/2 left-2 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden
                        />
                        <Input
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Buscar por nombre, ciudad o partido judicial…"
                            className="pl-8"
                            aria-label="Buscar juzgados"
                        />
                    </div>
                    <Select
                        value={jurisdiction === '' ? ALL : jurisdiction}
                        onValueChange={(v) =>
                            setJurisdiction(v === ALL ? '' : v)
                        }
                    >
                        <SelectTrigger
                            className="w-full"
                            aria-label="Filtrar por jurisdicción"
                        >
                            <SelectValue placeholder="Todas las jurisdicciones" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>
                                Todas las jurisdicciones
                            </SelectItem>
                            {options.jurisdictions.map((opt) => (
                                <SelectItem key={opt.value} value={opt.value}>
                                    {opt.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <div className="rounded-md border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Nombre</TableHead>
                                <TableHead>Tipo</TableHead>
                                <TableHead>Jurisdicción</TableHead>
                                <TableHead>Localidad</TableHead>
                                <TableHead>Partido judicial</TableHead>
                                <TableHead className="text-right">
                                    Acciones
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {filteredCourts.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={6}
                                        className="py-12 text-center"
                                    >
                                        <EmptyCourtsState
                                            isFiltered={Boolean(
                                                q || jurisdiction,
                                            )}
                                            canCreate={permissions.canCreate}
                                            onCreate={openCreate}
                                        />
                                    </TableCell>
                                </TableRow>
                            )}
                            {filteredCourts.map((court) => (
                                <TableRow key={court.id}>
                                    <TableCell className="font-medium">
                                        {court.name}
                                    </TableCell>
                                    <TableCell className="text-sm">
                                        {court.type ?? '—'}
                                    </TableCell>
                                    <TableCell>
                                        {court.jurisdiction ? (
                                            <Badge variant="secondary">
                                                {findLabel(
                                                    court.jurisdiction,
                                                    options.jurisdictions,
                                                )}
                                            </Badge>
                                        ) : (
                                            <span className="text-muted-foreground">
                                                —
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-sm">
                                        {court.city ?? '—'}
                                    </TableCell>
                                    <TableCell className="text-sm text-muted-foreground">
                                        {court.judicial_district ?? '—'}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {permissions.canCreate && (
                                            <PermissionGate
                                                roleAny={[
                                                    'admin',
                                                    'direccion',
                                                    'administrativo',
                                                    'abogado',
                                                ]}
                                            >
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        openEdit(court)
                                                    }
                                                    aria-label={`Editar ${court.name}`}
                                                >
                                                    <Pencil className="h-4 w-4" />
                                                </Button>
                                            </PermissionGate>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                {courts.last_page > 1 && (
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="text-sm text-muted-foreground">
                            Mostrando {courts.from ?? 0}–{courts.to ?? 0} de{' '}
                            {courts.total}
                        </p>
                        <div className="flex flex-wrap items-center gap-1">
                            {courts.links.map((link, i) => (
                                <Button
                                    key={i}
                                    variant={
                                        link.active ? 'default' : 'outline'
                                    }
                                    size="sm"
                                    disabled={!link.url}
                                    asChild={Boolean(link.url)}
                                >
                                    {link.url ? (
                                        <Link href={link.url} preserveScroll>
                                            <span
                                                dangerouslySetInnerHTML={{
                                                    __html: link.label,
                                                }}
                                            />
                                        </Link>
                                    ) : (
                                        <span
                                            dangerouslySetInnerHTML={{
                                                __html: link.label,
                                            }}
                                        />
                                    )}
                                </Button>
                            ))}
                        </div>
                    </div>
                )}
            </div>

            <CourtFormSheet
                open={sheetOpen}
                onOpenChange={setSheetOpen}
                court={editing}
                jurisdictionOptions={options.jurisdictions}
            />
        </AppLayout>
    );
}

function findLabel(value: string, options: EnumOption[]): string {
    return options.find((o) => o.value === value)?.label ?? value;
}

type CourtFormSheetProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    court: CourtResource | null;
    jurisdictionOptions: EnumOption[];
};

function CourtFormSheet({
    open,
    onOpenChange,
    court,
    jurisdictionOptions,
}: CourtFormSheetProps) {
    const form = useForm<CourtFormData>(buildInitial(court));

    useEffect(() => {
        if (open) {
            form.setData(buildInitial(court));
            form.clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, court]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        const payload = {
            name: form.data.name,
            type: form.data.type,
            jurisdiction: form.data.jurisdiction,
            city: form.data.city,
            judicial_district: form.data.judicial_district || null,
            address: form.data.address || null,
            phone: form.data.phone || null,
            email: form.data.email || null,
            notes: form.data.notes || null,
        };

        form.transform(() => payload);

        const onCleanup = () => onOpenChange(false);

        if (court) {
            form.put(`/juzgados/${court.id}`, {
                preserveScroll: true,
                onSuccess: onCleanup,
            });

            return;
        }

        form.post('/juzgados', {
            preserveScroll: true,
            onSuccess: onCleanup,
        });
    };

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent className="sm:max-w-md">
                <SheetHeader>
                    <SheetTitle>
                        {court ? 'Editar juzgado' : 'Nuevo juzgado'}
                    </SheetTitle>
                    <SheetDescription>
                        Datos del juzgado o tribunal para asociarlo a
                        procedimientos del despacho.
                    </SheetDescription>
                </SheetHeader>

                <form
                    onSubmit={submit}
                    className="flex flex-1 flex-col gap-4 overflow-y-auto px-4"
                >
                    <div className="grid gap-2">
                        <Label htmlFor="court_name">
                            Nombre
                            <span className="ml-1 text-red-600">*</span>
                        </Label>
                        <Input
                            id="court_name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            required
                            maxLength={200}
                        />
                        <InputError message={form.errors.name} />
                    </div>

                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="court_type">
                                Tipo
                                <span className="ml-1 text-red-600">*</span>
                            </Label>
                            <Input
                                id="court_type"
                                value={form.data.type}
                                onChange={(e) =>
                                    form.setData('type', e.target.value)
                                }
                                placeholder="Juzgado de Primera Instancia, AP…"
                                required
                                maxLength={60}
                            />
                            <InputError message={form.errors.type} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="court_jurisdiction">
                                Jurisdicción
                                <span className="ml-1 text-red-600">*</span>
                            </Label>
                            <Select
                                value={form.data.jurisdiction || undefined}
                                onValueChange={(v) =>
                                    form.setData(
                                        'jurisdiction',
                                        v as Jurisdiction,
                                    )
                                }
                            >
                                <SelectTrigger
                                    id="court_jurisdiction"
                                    className="w-full"
                                    aria-required
                                >
                                    <SelectValue placeholder="Selecciona…" />
                                </SelectTrigger>
                                <SelectContent>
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
                    </div>

                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="court_city">
                                Ciudad
                                <span className="ml-1 text-red-600">*</span>
                            </Label>
                            <Input
                                id="court_city"
                                value={form.data.city}
                                onChange={(e) =>
                                    form.setData('city', e.target.value)
                                }
                                required
                                maxLength={120}
                            />
                            <InputError message={form.errors.city} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="court_district">
                                Partido judicial
                            </Label>
                            <Input
                                id="court_district"
                                value={form.data.judicial_district}
                                onChange={(e) =>
                                    form.setData(
                                        'judicial_district',
                                        e.target.value,
                                    )
                                }
                                maxLength={120}
                            />
                            <InputError
                                message={form.errors.judicial_district}
                            />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="court_address">Dirección</Label>
                        <Input
                            id="court_address"
                            value={form.data.address}
                            onChange={(e) =>
                                form.setData('address', e.target.value)
                            }
                            maxLength={500}
                        />
                        <InputError message={form.errors.address} />
                    </div>

                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="court_phone">Teléfono</Label>
                            <Input
                                id="court_phone"
                                type="tel"
                                value={form.data.phone}
                                onChange={(e) =>
                                    form.setData('phone', e.target.value)
                                }
                                maxLength={40}
                            />
                            <InputError message={form.errors.phone} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="court_email">Email</Label>
                            <Input
                                id="court_email"
                                type="email"
                                value={form.data.email}
                                onChange={(e) =>
                                    form.setData('email', e.target.value)
                                }
                                maxLength={255}
                            />
                            <InputError message={form.errors.email} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="court_notes">Notas internas</Label>
                        <textarea
                            id="court_notes"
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
                        {court ? 'Guardar cambios' : 'Crear juzgado'}
                    </Button>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}

function EmptyCourtsState({
    isFiltered,
    canCreate,
    onCreate,
}: {
    isFiltered: boolean;
    canCreate: boolean;
    onCreate: () => void;
}) {
    if (isFiltered) {
        return (
            <div className="flex flex-col items-center gap-2 text-muted-foreground">
                <Search className="size-6" aria-hidden />
                <p className="text-sm">
                    No hay juzgados para los filtros aplicados.
                </p>
            </div>
        );
    }

    return (
        <div className="flex flex-col items-center gap-2 text-muted-foreground">
            <Building2 className="size-6" aria-hidden />
            <p className="text-sm">No hay juzgados en el catálogo todavía.</p>
            {canCreate && (
                <Button variant="link" size="sm" onClick={onCreate}>
                    Crear el primero
                </Button>
            )}
        </div>
    );
}
