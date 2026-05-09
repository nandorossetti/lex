import { Head, Link, router } from '@inertiajs/react';
import { Eye, Pencil, Plus, Search, Trash2, Users } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import Heading from '@/components/heading';
import { PermissionGate } from '@/components/permission-gate';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useInitials } from '@/hooks/use-initials';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import type { ClientListRow, ClientOptions, ClientType } from '@/types/clients';

type PaginatedLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type Paginated<T> = {
    data: T[];
    links: PaginatedLink[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
};

type Filters = {
    q: string;
    type?: ClientType | '';
    document_type?: string;
};

type Props = {
    clients: Paginated<ClientListRow>;
    filters: Filters;
    options: ClientOptions;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Clientes', href: '/clientes' },
];

const ALL = '__all__';

const TYPE_LABELS: Record<ClientType, string> = {
    persona_fisica: 'Persona física',
    persona_juridica: 'Persona jurídica',
    autonomo: 'Autónomo',
    comunidad_propietarios: 'Comunidad de propietarios',
    administracion: 'Administración pública',
    otro: 'Otro',
};

export default function ClientsIndex({ clients, filters, options }: Props) {
    const initials = useInitials();
    const [q, setQ] = useState(filters.q ?? '');
    const [type, setType] = useState<string>(filters.type ?? '');
    const [documentType, setDocumentType] = useState<string>(
        filters.document_type ?? '',
    );

    const isMounted = useRef(false);

    // Debounce + reload server-side al cambiar cualquiera de los filtros.
    useEffect(() => {
        if (!isMounted.current) {
            isMounted.current = true;

            return;
        }

        const handle = window.setTimeout(() => {
            router.get(
                '/clientes',
                {
                    q: q || undefined,
                    type: type || undefined,
                    document_type: documentType || undefined,
                },
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                    only: ['clients', 'filters'],
                },
            );
        }, 400);

        return () => {
            window.clearTimeout(handle);
        };
    }, [q, type, documentType]);

    const handleDelete = (client: ClientListRow) => {
        const confirmed = window.confirm(
            `¿Eliminar definitivamente a "${client.display_name}"? Se hará un soft-delete y se podrá recuperar desde la base de datos.`,
        );

        if (!confirmed) {
            return;
        }

        router.delete(`/clientes/${client.id}`, {
            preserveScroll: true,
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Clientes" />

            <div className="flex flex-col gap-6 p-3 lg:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title="Clientes"
                        description="Personas físicas, jurídicas y entidades con expedientes vinculados al despacho."
                    />
                    <PermissionGate permission="clients.create">
                        <Button asChild>
                            <Link href="/clientes/crear">
                                <Plus className="mr-2 h-4 w-4" />
                                Nuevo cliente
                            </Link>
                        </Button>
                    </PermissionGate>
                </div>

                {/* Filtros */}
                <div className="grid gap-3 md:grid-cols-[1fr_220px_220px]">
                    <div className="relative">
                        <Search
                            className="absolute top-1/2 left-2 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden
                        />
                        <Input
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Buscar por nombre, razón social, DNI/NIF…"
                            className="pl-8"
                            aria-label="Buscar clientes"
                        />
                    </div>

                    <Select
                        value={type === '' ? ALL : type}
                        onValueChange={(v) => setType(v === ALL ? '' : v)}
                    >
                        <SelectTrigger
                            className="w-full"
                            aria-label="Filtrar por tipo"
                        >
                            <SelectValue placeholder="Todos los tipos" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>Todos los tipos</SelectItem>
                            {options.types.map((opt) => (
                                <SelectItem key={opt.value} value={opt.value}>
                                    {opt.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={documentType === '' ? ALL : documentType}
                        onValueChange={(v) =>
                            setDocumentType(v === ALL ? '' : v)
                        }
                    >
                        <SelectTrigger
                            className="w-full"
                            aria-label="Filtrar por tipo de documento"
                        >
                            <SelectValue placeholder="Todos los documentos" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>
                                Todos los documentos
                            </SelectItem>
                            {options.document_types.map((opt) => (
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
                                <TableHead>Nombre / Razón social</TableHead>
                                <TableHead>Documento</TableHead>
                                <TableHead>Tipo</TableHead>
                                <TableHead>Teléfono</TableHead>
                                <TableHead>Email</TableHead>
                                <TableHead>Creado</TableHead>
                                <TableHead className="text-right">
                                    Acciones
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {clients.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={7}
                                        className="py-12 text-center"
                                    >
                                        <EmptyClientsState
                                            isFiltered={Boolean(
                                                q || type || documentType,
                                            )}
                                        />
                                    </TableCell>
                                </TableRow>
                            )}
                            {clients.data.map((client) => (
                                <TableRow key={client.id}>
                                    <TableCell className="font-medium">
                                        <Link
                                            href={`/clientes/${client.id}`}
                                            className="inline-flex items-center gap-2 hover:underline"
                                        >
                                            <Avatar className="size-7">
                                                <AvatarFallback className="text-[10px]">
                                                    {initials(
                                                        client.display_name,
                                                    )}
                                                </AvatarFallback>
                                            </Avatar>
                                            <span className="truncate">
                                                {client.display_name}
                                            </span>
                                        </Link>
                                    </TableCell>
                                    <TableCell className="text-sm">
                                        {client.document_number ? (
                                            <span className="inline-flex items-center gap-1">
                                                <Badge variant="outline">
                                                    {client.document_type?.toUpperCase() ??
                                                        '—'}
                                                </Badge>
                                                <span className="font-mono text-xs">
                                                    {client.document_number}
                                                </span>
                                            </span>
                                        ) : (
                                            <span className="text-muted-foreground">
                                                —
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        <Badge variant="secondary">
                                            {TYPE_LABELS[client.type] ??
                                                client.type}
                                        </Badge>
                                    </TableCell>
                                    <TableCell className="text-sm">
                                        {client.primary_phone ?? (
                                            <span className="text-muted-foreground">
                                                —
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-sm">
                                        {client.primary_email ?? (
                                            <span className="text-muted-foreground">
                                                —
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-sm text-muted-foreground">
                                        {client.created_at
                                            ? new Date(
                                                  client.created_at,
                                              ).toLocaleDateString('es-ES')
                                            : '—'}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <div className="inline-flex items-center gap-1">
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                asChild
                                                aria-label={`Ver ${client.display_name}`}
                                            >
                                                <Link
                                                    href={`/clientes/${client.id}`}
                                                >
                                                    <Eye className="h-4 w-4" />
                                                </Link>
                                            </Button>
                                            <PermissionGate permission="clients.update">
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    asChild
                                                    aria-label={`Editar ${client.display_name}`}
                                                >
                                                    <Link
                                                        href={`/clientes/${client.id}/editar`}
                                                    >
                                                        <Pencil className="h-4 w-4" />
                                                    </Link>
                                                </Button>
                                            </PermissionGate>
                                            <PermissionGate permission="clients.delete">
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        handleDelete(client)
                                                    }
                                                    aria-label={`Eliminar ${client.display_name}`}
                                                >
                                                    <Trash2 className="h-4 w-4 text-red-600" />
                                                </Button>
                                            </PermissionGate>
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                {clients.last_page > 1 && (
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="text-sm text-muted-foreground">
                            Mostrando {clients.from ?? 0}–{clients.to ?? 0} de{' '}
                            {clients.total}
                        </p>
                        <div className="flex flex-wrap items-center gap-1">
                            {clients.links.map((link, i) => (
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
        </AppLayout>
    );
}

function EmptyClientsState({ isFiltered }: { isFiltered: boolean }) {
    if (isFiltered) {
        return (
            <div className="flex flex-col items-center gap-2 text-muted-foreground">
                <Search className="size-6" aria-hidden />
                <p className="text-sm">
                    No hay clientes que coincidan con los filtros aplicados.
                </p>
            </div>
        );
    }

    return (
        <div className="flex flex-col items-center gap-2 text-muted-foreground">
            <Users className="size-6" aria-hidden />
            <p className="text-sm">Sin clientes registrados todavía.</p>
            <PermissionGate permission="clients.create">
                <Link
                    href="/clientes/crear"
                    className="text-sm font-medium underline"
                >
                    Crear el primero
                </Link>
            </PermissionGate>
        </div>
    );
}
