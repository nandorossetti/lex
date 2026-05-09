import { Head } from '@inertiajs/react';
import { Clock3 } from 'lucide-react';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';

type ModulePlaceholderProps = {
    title: string;
    description: string;
    phase: string;
};

export default function ModulePlaceholder({
    title,
    description,
    phase,
}: ModulePlaceholderProps) {
    return (
        <AppLayout>
            <Head title={title} />
            <div className="flex h-full flex-1 flex-col gap-6 p-3 lg:p-6">
                <div className="space-y-1">
                    <p className="text-sm font-medium text-muted-foreground">
                        {phase}
                    </p>
                    <h1 className="text-2xl font-semibold tracking-normal">
                        {title}
                    </h1>
                </div>

                <Card className="max-w-3xl rounded-lg">
                    <CardHeader>
                        <div className="flex items-center gap-3">
                            <div className="flex size-9 items-center justify-center rounded-md bg-muted">
                                <Clock3 className="size-4 text-muted-foreground" />
                            </div>
                            <div>
                                <CardTitle>Bloque pendiente</CardTitle>
                                <CardDescription>{description}</CardDescription>
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent className="text-sm text-muted-foreground">
                        La fase 0 deja creada la navegación y el layout
                        autenticado. La funcionalidad de este módulo se
                        implementará con validación, policies, auditoría,
                        pruebas y documentación.
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
