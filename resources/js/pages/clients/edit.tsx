import { Head } from '@inertiajs/react';

import { ClientForm } from '@/components/clients/ClientForm';
import Heading from '@/components/heading';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import type { ClientOptions, ClientResource } from '@/types/clients';

type Props = {
    client: ClientResource;
    options: ClientOptions;
};

export default function ClientsEdit({ client, options }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Clientes', href: '/clientes' },
        { title: client.display_name, href: `/clientes/${client.id}` },
        { title: 'Editar', href: `/clientes/${client.id}/editar` },
    ];

    // En `edit` el controller ya fuerza la presentación completa (forceFull),
    // por lo que el rol que llega a esta pantalla siempre tiene permiso para
    // ver y editar campos sensibles.
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Editar · ${client.display_name}`} />

            <div className="mx-auto flex w-full max-w-4xl flex-col gap-6 p-3 lg:p-6">
                <Heading
                    title={`Editar · ${client.display_name}`}
                    description="Actualiza datos identificativos, contacto, direcciones y notas internas."
                />

                <ClientForm
                    mode="edit"
                    client={client}
                    options={options}
                    canSeeSensitive
                />
            </div>
        </AppLayout>
    );
}
