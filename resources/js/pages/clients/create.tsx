import { Head } from '@inertiajs/react';

import { ClientForm } from '@/components/clients/ClientForm';
import Heading from '@/components/heading';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import type { ClientOptions } from '@/types/clients';

type Props = {
    options: ClientOptions;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Clientes', href: '/clientes' },
    { title: 'Nuevo cliente', href: '/clientes/crear' },
];

export default function ClientsCreate({ options }: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Nuevo cliente" />

            <div className="mx-auto flex w-full max-w-4xl flex-col gap-6 p-3 lg:p-6">
                <Heading
                    title="Nuevo cliente"
                    description="Registra una persona física, jurídica u otra entidad. La detección de duplicados es automática mientras escribes."
                />

                <ClientForm mode="create" options={options} />
            </div>
        </AppLayout>
    );
}
