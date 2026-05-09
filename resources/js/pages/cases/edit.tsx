import { Head } from '@inertiajs/react';

import { CaseForm } from '@/components/cases/CaseForm';
import Heading from '@/components/heading';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import type { CaseEditResource, CaseOptions } from '@/types/cases';

type Props = {
    case: CaseEditResource;
    options: CaseOptions;
};

export default function CasesEdit({ case: legalCase, options }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Expedientes', href: '/expedientes' },
        {
            title: legalCase.number,
            href: `/expedientes/${legalCase.id}`,
        },
        {
            title: 'Editar',
            href: `/expedientes/${legalCase.id}/editar`,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Editar expediente ${legalCase.number}`} />

            <div className="mx-auto flex w-full max-w-4xl flex-col gap-6 p-3 lg:p-6">
                <Heading
                    title={`Editar expediente ${legalCase.number}`}
                    description={
                        legalCase.title
                            ? `Modificando: ${legalCase.title}`
                            : 'Actualiza estado, prioridad, descripción y notas internas.'
                    }
                />

                <CaseForm mode="edit" options={options} legalCase={legalCase} />
            </div>
        </AppLayout>
    );
}
