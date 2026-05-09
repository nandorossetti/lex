import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ChevronDown, Pencil } from 'lucide-react';
import { useState } from 'react';

import { ClientCasesTable } from '@/components/clients/ClientCasesTable';
import { ClientContactsTable } from '@/components/clients/ClientContactsTable';
import Heading from '@/components/heading';
import { PermissionGate } from '@/components/permission-gate';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useInitials } from '@/hooks/use-initials';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';
import type {
    ClientAddress,
    ClientResource,
    ClientType,
} from '@/types/clients';

type Props = {
    client: ClientResource;
};

const TYPE_LABELS: Record<ClientType, string> = {
    persona_fisica: 'Persona física',
    persona_juridica: 'Persona jurídica',
    autonomo: 'Autónomo',
    comunidad_propietarios: 'Comunidad de propietarios',
    administracion: 'Administración pública',
    otro: 'Otro',
};

const CHANNEL_LABELS: Record<string, string> = {
    email: 'Correo electrónico',
    telefono: 'Teléfono',
    whatsapp: 'WhatsApp',
    postal: 'Correo postal',
};

export default function ClientsShow({ client }: Props) {
    const initials = useInitials();
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Clientes', href: '/clientes' },
        {
            title: client.display_name,
            href: `/clientes/${client.id}`,
        },
    ];

    const canSeeSensitive =
        client.notes !== null ||
        client.fiscal_address !== null ||
        client.notification_address !== null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={client.display_name} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="flex items-start gap-3">
                        <Avatar className="size-12">
                            <AvatarFallback className="text-sm font-semibold">
                                {initials(client.display_name)}
                            </AvatarFallback>
                        </Avatar>
                        <Heading
                            title={client.display_name}
                            description={`${TYPE_LABELS[client.type] ?? client.type}${
                                client.document_number
                                    ? ` · ${client.document_type?.toUpperCase() ?? ''} ${client.document_number}`
                                    : ''
                            }`}
                        />
                    </div>
                    <div className="flex items-center gap-2">
                        <Button variant="outline" asChild>
                            <Link href="/clientes">
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Volver al listado
                            </Link>
                        </Button>
                        <PermissionGate permission="clients.update">
                            <Button asChild>
                                <Link href={`/clientes/${client.id}/editar`}>
                                    <Pencil className="mr-2 h-4 w-4" />
                                    Editar
                                </Link>
                            </Button>
                        </PermissionGate>
                    </div>
                </div>

                <SummaryCard client={client} />

                <Tabs defaultValue="data">
                    <TabsList>
                        <TabsTrigger value="data">Datos</TabsTrigger>
                        <TabsTrigger value="contacts">
                            Contactos ({client.contacts.length})
                        </TabsTrigger>
                        <TabsTrigger value="cases">Expedientes</TabsTrigger>
                    </TabsList>

                    <TabsContent value="data" className="space-y-3 pt-4">
                        <CollapsibleSection
                            title="Datos personales"
                            defaultOpen
                        >
                            <DetailsCard client={client} />
                        </CollapsibleSection>

                        {canSeeSensitive && (
                            <>
                                {(client.fiscal_address ||
                                    client.notification_address) && (
                                    <CollapsibleSection title="Direcciones">
                                        <AddressesCard client={client} />
                                    </CollapsibleSection>
                                )}
                                {client.notes && (
                                    <CollapsibleSection title="Notas internas">
                                        <NotesCard client={client} />
                                    </CollapsibleSection>
                                )}
                            </>
                        )}
                    </TabsContent>

                    <TabsContent value="contacts" className="pt-4">
                        <ClientContactsTable contacts={client.contacts} />
                    </TabsContent>

                    <TabsContent value="cases" className="pt-4">
                        <ClientCasesTable />
                    </TabsContent>
                </Tabs>
            </div>
        </AppLayout>
    );
}

function CollapsibleSection({
    title,
    defaultOpen = false,
    children,
}: {
    title: string;
    defaultOpen?: boolean;
    children: React.ReactNode;
}) {
    const [open, setOpen] = useState(defaultOpen);

    return (
        <Collapsible open={open} onOpenChange={setOpen}>
            <Card>
                <CardHeader>
                    <CollapsibleTrigger className="flex w-full items-center justify-between gap-2 text-left focus-visible:rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none">
                        <CardTitle className="text-base">{title}</CardTitle>
                        <ChevronDown
                            className={cn(
                                'size-4 text-muted-foreground transition-transform',
                                open ? 'rotate-180' : '',
                            )}
                            aria-hidden
                        />
                    </CollapsibleTrigger>
                </CardHeader>
                <CollapsibleContent>
                    <CardContent>{children}</CardContent>
                </CollapsibleContent>
            </Card>
        </Collapsible>
    );
}

function SummaryCard({ client }: { client: ClientResource }) {
    return (
        <Card>
            <CardContent className="grid gap-4 pt-6 md:grid-cols-3">
                <Field label="Tipo">
                    <Badge variant="secondary">
                        {TYPE_LABELS[client.type] ?? client.type}
                    </Badge>
                </Field>
                <Field label="Documento">
                    {client.document_number ? (
                        <span className="inline-flex items-center gap-1">
                            <Badge variant="outline">
                                {client.document_type?.toUpperCase() ?? '—'}
                            </Badge>
                            <span className="font-mono text-xs">
                                {client.document_number}
                            </span>
                        </span>
                    ) : (
                        <span className="text-muted-foreground">—</span>
                    )}
                </Field>
                <Field label="Canal preferente">
                    {client.preferred_contact_channel
                        ? (CHANNEL_LABELS[client.preferred_contact_channel] ??
                          client.preferred_contact_channel)
                        : '—'}
                </Field>
            </CardContent>
        </Card>
    );
}

function DetailsCard({ client }: { client: ClientResource }) {
    return (
        <div className="grid gap-4 md:grid-cols-2">
            {client.name && <Field label="Nombre">{client.name}</Field>}
            {client.surname && (
                <Field label="Apellidos">{client.surname}</Field>
            )}
            {client.business_name && (
                <Field label="Razón social">{client.business_name}</Field>
            )}
            {client.birth_date && (
                <Field label="Fecha de nacimiento">
                    {new Date(client.birth_date).toLocaleDateString('es-ES')}
                </Field>
            )}
            {client.nationality && (
                <Field label="Nacionalidad">{client.nationality}</Field>
            )}
            {client.marital_status && (
                <Field label="Estado civil">{client.marital_status}</Field>
            )}
            {client.profession && (
                <Field label="Profesión">{client.profession}</Field>
            )}
            {client.data_protection_notice_delivered_at && (
                <Field label="Cláusula RGPD entregada">
                    {new Date(
                        client.data_protection_notice_delivered_at,
                    ).toLocaleDateString('es-ES')}
                </Field>
            )}
        </div>
    );
}

function AddressesCard({ client }: { client: ClientResource }) {
    return (
        <div className="grid gap-6 md:grid-cols-2">
            {client.fiscal_address && (
                <AddressBlock
                    label="Dirección fiscal"
                    address={client.fiscal_address}
                />
            )}
            {client.notification_address && (
                <AddressBlock
                    label="Dirección de notificaciones"
                    address={client.notification_address}
                />
            )}
        </div>
    );
}

function NotesCard({ client }: { client: ClientResource }) {
    return <p className="text-sm whitespace-pre-line">{client.notes}</p>;
}

function AddressBlock({
    label,
    address,
}: {
    label: string;
    address: NonNullable<ClientAddress>;
}) {
    const lines = [
        address.street,
        [address.postal_code, address.city].filter(Boolean).join(' '),
        [address.province, address.country].filter(Boolean).join(', '),
    ].filter((l) => typeof l === 'string' && l.trim().length > 0);

    if (lines.length === 0) {
        return null;
    }

    return (
        <div>
            <p className="mb-1 text-xs font-medium text-muted-foreground uppercase">
                {label}
            </p>
            <address className="text-sm whitespace-pre-line not-italic">
                {lines.join('\n')}
            </address>
        </div>
    );
}

function Field({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div>
            <p className="mb-1 text-xs font-medium text-muted-foreground uppercase">
                {label}
            </p>
            <div className="text-sm">{children}</div>
        </div>
    );
}
