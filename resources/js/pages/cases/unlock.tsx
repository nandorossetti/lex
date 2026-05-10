import { Head, useForm } from '@inertiajs/react';
import { Lock, ShieldAlert } from 'lucide-react';
import { useState } from 'react';

import { ConfirmDialog } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type Props = {
    case: {
        id: number;
        number: string;
        title: string;
    };
    /** True si el expediente tiene una contraseña ya establecida. */
    hasPassword: boolean;
    /** True si el usuario actual puede resetear la contraseña (admin). */
    canReset: boolean;
};

export default function CaseUnlock({
    case: legalCase,
    hasPassword,
    canReset,
}: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Expedientes', href: '/expedientes' },
        {
            title: legalCase.number,
            href: `/expedientes/${legalCase.id}/desbloquear`,
        },
    ];

    const form = useForm<{ access_password: string }>({
        access_password: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(`/expedientes/${legalCase.id}/desbloquear`, {
            preserveScroll: true,
            onFinish: () => form.reset('access_password'),
        });
    };

    const [resetOpen, setResetOpen] = useState(false);
    const resetForm = useForm<{ reason: string }>({ reason: '' });

    const submitReset = () => {
        resetForm.post(`/expedientes/${legalCase.id}/resetear-contrasena`, {
            preserveScroll: true,
            onSuccess: () => {
                setResetOpen(false);
                resetForm.reset('reason');
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Desbloquear ${legalCase.number}`} />
            <div className="mx-auto flex w-full max-w-md flex-col gap-6 p-3 lg:p-6">
                <Heading
                    title="Expediente protegido"
                    description={`Introduce la contraseña para abrir el expediente ${legalCase.number}.`}
                />

                <div className="rounded-md border border-warning/40 bg-warning/10 p-4 text-sm">
                    <div className="flex items-start gap-2">
                        <ShieldAlert
                            className="mt-0.5 size-4 text-warning"
                            aria-hidden
                        />
                        <div className="flex-1">
                            <p className="font-medium text-warning">
                                {legalCase.title}
                            </p>
                            <p className="mt-1 text-muted-foreground">
                                Este expediente está marcado como especialmente
                                protegido (Art. 9 RGPD). Solo quienes conozcan
                                la contraseña pueden abrirlo, ver sus documentos
                                y comunicaciones.
                            </p>
                        </div>
                    </div>
                </div>

                {hasPassword ? (
                    <form onSubmit={submit} className="grid gap-4">
                        <div className="grid gap-2">
                            <Label htmlFor="access_password" required>
                                Contraseña de acceso
                            </Label>
                            <Input
                                id="access_password"
                                type="password"
                                autoFocus
                                autoComplete="off"
                                value={form.data.access_password}
                                onChange={(e) =>
                                    form.setData(
                                        'access_password',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.access_password} />
                        </div>

                        <Button
                            type="submit"
                            disabled={
                                form.processing || !form.data.access_password
                            }
                        >
                            <Lock className="mr-2 size-4" aria-hidden />
                            Desbloquear
                        </Button>
                    </form>
                ) : (
                    <div className="rounded-md border border-destructive/40 bg-destructive/10 p-4 text-sm">
                        <p className="font-medium text-destructive">
                            Sin contraseña establecida
                        </p>
                        <p className="mt-1 text-muted-foreground">
                            El expediente exige contraseña pero todavía no se ha
                            definido. Pide al responsable o al admin que
                            establezca una desde la edición del expediente.
                        </p>
                    </div>
                )}

                {canReset && (
                    <div className="border-t border-border/60 pt-4">
                        <p className="text-xs text-muted-foreground">
                            ¿Contraseña olvidada?
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="mt-2"
                            onClick={() => setResetOpen(true)}
                        >
                            Resetear contraseña (admin)
                        </Button>
                    </div>
                )}
            </div>

            <ConfirmDialog
                open={resetOpen}
                onOpenChange={setResetOpen}
                title="Resetear contraseña del expediente"
                description={
                    <div className="space-y-3">
                        <p>
                            Esta acción borra la contraseña actual del
                            expediente. El responsable deberá establecer una
                            nueva al editar el expediente. La acción queda
                            registrada en auditoría con el motivo que indiques.
                        </p>
                        <div className="grid gap-2 text-left">
                            <Label htmlFor="reset-reason" required>
                                Motivo del reset
                            </Label>
                            <Textarea
                                id="reset-reason"
                                rows={3}
                                value={resetForm.data.reason}
                                onChange={(e) =>
                                    resetForm.setData('reason', e.target.value)
                                }
                                placeholder="Ej. el responsable ha olvidado la contraseña; lo solicita por escrito el {fecha}."
                            />
                            <InputError message={resetForm.errors.reason} />
                        </div>
                    </div>
                }
                confirmLabel="Resetear contraseña"
                variant="destructive"
                onConfirm={submitReset}
            />
        </AppLayout>
    );
}
