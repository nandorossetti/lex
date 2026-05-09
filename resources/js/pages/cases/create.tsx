import { Head } from '@inertiajs/react';

import { CaseForm } from '@/components/cases/CaseForm';
import Heading from '@/components/heading';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import type { CaseOptions } from '@/types/cases';

type Props = {
    options: CaseOptions;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Expedientes', href: '/expedientes' },
    { title: 'Nuevo expediente', href: '/expedientes/crear' },
];

export default function CasesCreate({ options }: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Nuevo expediente" />

            <div className="mx-auto w-full max-w-4xl space-y-6 px-6 py-6">
                <Heading
                    title="Nuevo expediente"
                    description="Crea un asunto vinculado a un cliente existente. Después podrás añadir partes, procedimiento y documentos."
                />

                <CaseForm mode="create" options={options} />
            </div>
        </AppLayout>
    );
}
