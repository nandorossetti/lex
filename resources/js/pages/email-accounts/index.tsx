import { Head, useForm } from '@inertiajs/react';
import axios from 'axios';
import {
    AlertCircle,
    CheckCircle2,
    Mail,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';

import { ConfirmDialog } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Reveal } from '@/components/reveal';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type Encryption = 'ssl' | 'tls' | 'none';

type Account = {
    id: number;
    label: string;
    email: string;
    imap_host: string;
    imap_port: number;
    imap_encryption: Encryption;
    is_active: boolean;
    last_synced_at: string | null;
    last_sync_error: string | null;
};

type Preset = {
    name: string;
    host: string;
    port: number;
    encryption: Encryption;
};

type Option = { value: string; label: string };

type Props = {
    accounts: Account[];
    options: { encryptions: Option[] };
    presets: Preset[];
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Email', href: '/email' },
    { title: 'Cuentas', href: '/configuracion/email/cuentas' },
];

type FormData = {
    label: string;
    email: string;
    imap_host: string;
    imap_port: number;
    imap_encryption: Encryption;
    imap_username: string;
    imap_password: string;
    is_active: boolean;
};

const emptyForm = (): FormData => ({
    label: '',
    email: '',
    imap_host: 'imap.gmail.com',
    imap_port: 993,
    imap_encryption: 'ssl',
    imap_username: '',
    imap_password: '',
    is_active: true,
});

function fmtDateTime(value: string | null): string {
    if (!value) {
return 'Nunca';
}

    try {
        return new Date(value).toLocaleString('es-ES');
    } catch {
        return value;
    }
}

export default function EmailAccountsIndex({
    accounts,
    options,
    presets,
}: Props) {
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<Account | null>(null);
    const [deleting, setDeleting] = useState<Account | null>(null);
    const [testStatus, setTestStatus] = useState<{
        ok: boolean;
        message: string;
    } | null>(null);

    const form = useForm<FormData>(emptyForm());
    const deleteForm = useForm({});

    const openCreate = () => {
        setEditing(null);
        form.setData(emptyForm());
        form.clearErrors();
        setTestStatus(null);
        setOpen(true);
    };

    const openEdit = (account: Account) => {
        setEditing(account);
        form.setData({
            label: account.label,
            email: account.email,
            imap_host: account.imap_host,
            imap_port: account.imap_port,
            imap_encryption: account.imap_encryption,
            imap_username: account.email,
            imap_password: '',
            is_active: account.is_active,
        });
        form.clearErrors();
        setTestStatus(null);
        setOpen(true);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        if (editing) {
            form.put(
                `/configuracion/email/cuentas/${editing.id}`,
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        setOpen(false);
                        form.reset();
                    },
                },
            );
        } else {
            form.post('/configuracion/email/cuentas', {
                preserveScroll: true,
                onSuccess: () => {
                    setOpen(false);
                    form.reset();
                },
            });
        }
    };

    const applyPreset = (preset: Preset) => {
        form.setData((prev) => ({
            ...prev,
            imap_host: preset.host,
            imap_port: preset.port,
            imap_encryption: preset.encryption,
        }));
    };

    const testConnection = async () => {
        if (!editing) {
            setTestStatus({
                ok: false,
                message: 'Guarda la cuenta antes de probar la conexión.',
            });

            return;
        }

        try {
            const response = await axios.post(
                `/configuracion/email/cuentas/${editing.id}/test`,
            );
            setTestStatus({
                ok: true,
                message: `Conexión OK · ${response.data.inbox_count} mensajes en INBOX.`,
            });
        } catch (err) {
            const message =
                axios.isAxiosError(err) && err.response?.data?.error
                    ? err.response.data.error
                    : 'Conexión fallida.';
            setTestStatus({ ok: false, message });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Cuentas de email" />
            <div className="flex flex-col gap-6 p-3 lg:p-6">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <Heading
                        title="Cuentas de email"
                        description="Conecta tus buzones IMAP (Gmail con app password, Outlook IMAP, hosting estándar) para sincronizar correos y vincularlos a expedientes."
                    />
                    <Button onClick={openCreate}>
                        <Plus className="mr-2 size-4" aria-hidden />
                        Añadir cuenta
                    </Button>
                </div>

                <Reveal as="div" delay={40}>
                    <div className="rounded-md border bg-card">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Etiqueta</TableHead>
                                    <TableHead>Email</TableHead>
                                    <TableHead>Host</TableHead>
                                    <TableHead>Cifrado</TableHead>
                                    <TableHead>Última sincronización</TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead className="text-right">
                                        Acciones
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {accounts.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={7}
                                            className="py-12 text-center text-sm text-muted-foreground"
                                        >
                                            <Mail
                                                className="mx-auto mb-3 size-8 opacity-50"
                                                aria-hidden
                                            />
                                            <p className="font-medium">
                                                Aún no hay cuentas conectadas
                                            </p>
                                            <p>
                                                Añade tu primer buzón IMAP
                                                desde el botón superior.
                                            </p>
                                        </TableCell>
                                    </TableRow>
                                )}
                                {accounts.map((a) => (
                                    <TableRow key={a.id}>
                                        <TableCell className="font-medium">
                                            {a.label}
                                        </TableCell>
                                        <TableCell className="text-sm text-muted-foreground">
                                            {a.email}
                                        </TableCell>
                                        <TableCell className="font-mono text-sm">
                                            {a.imap_host}:{a.imap_port}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="outline">
                                                {a.imap_encryption.toUpperCase()}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-sm text-muted-foreground">
                                            {fmtDateTime(a.last_synced_at)}
                                            {a.last_sync_error && (
                                                <p className="mt-1 text-xs text-destructive">
                                                    <AlertCircle
                                                        className="mr-1 inline size-3"
                                                        aria-hidden
                                                    />
                                                    {a.last_sync_error}
                                                </p>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            {a.is_active ? (
                                                <Badge
                                                    variant="outline"
                                                    className="border-success/40 bg-success/10 text-success"
                                                >
                                                    Activa
                                                </Badge>
                                            ) : (
                                                <Badge variant="outline">
                                                    Pausada
                                                </Badge>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => openEdit(a)}
                                            >
                                                <Pencil
                                                    className="size-4"
                                                    aria-hidden
                                                />
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                className="text-destructive hover:text-destructive"
                                                onClick={() => setDeleting(a)}
                                            >
                                                <Trash2
                                                    className="size-4"
                                                    aria-hidden
                                                />
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                </Reveal>
            </div>

            {/* Crear / editar */}
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-w-xl">
                    <form onSubmit={submit} className="grid gap-4">
                        <DialogHeader>
                            <DialogTitle>
                                {editing
                                    ? 'Editar cuenta'
                                    : 'Añadir cuenta IMAP'}
                            </DialogTitle>
                            <DialogDescription>
                                {editing
                                    ? 'Modifica los datos de conexión. Deja la contraseña vacía para mantener la actual.'
                                    : 'Para Gmail necesitas una app password de Google (Cuenta → Seguridad → Contraseñas de aplicación). Para Outlook IMAP, sigue habilitando POP/IMAP en la cuenta.'}
                            </DialogDescription>
                        </DialogHeader>

                        {!editing && presets.length > 0 && (
                            <div className="grid gap-2">
                                <Label className="text-xs text-muted-foreground">
                                    Atajo: usa un preset
                                </Label>
                                <div className="flex flex-wrap gap-2">
                                    {presets.map((p) => (
                                        <Button
                                            key={p.name}
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() => applyPreset(p)}
                                        >
                                            {p.name}
                                        </Button>
                                    ))}
                                </div>
                            </div>
                        )}

                        <div className="grid gap-2">
                            <Label htmlFor="label" required>
                                Etiqueta
                            </Label>
                            <Input
                                id="label"
                                value={form.data.label}
                                onChange={(e) =>
                                    form.setData('label', e.target.value)
                                }
                                placeholder="Buzón principal"
                            />
                            <InputError message={form.errors.label} />
                        </div>

                        {!editing && (
                            <div className="grid gap-2">
                                <Label htmlFor="email" required>
                                    Email
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    value={form.data.email}
                                    onChange={(e) => {
                                        form.setData('email', e.target.value);

                                        if (
                                            !form.data.imap_username ||
                                            form.data.imap_username ===
                                                form.data.email
                                        ) {
                                            form.setData(
                                                'imap_username',
                                                e.target.value,
                                            );
                                        }
                                    }}
                                />
                                <InputError message={form.errors.email} />
                            </div>
                        )}

                        <div className="grid grid-cols-3 gap-3">
                            <div className="col-span-2 grid gap-2">
                                <Label htmlFor="imap_host" required>
                                    Servidor IMAP
                                </Label>
                                <Input
                                    id="imap_host"
                                    value={form.data.imap_host}
                                    onChange={(e) =>
                                        form.setData(
                                            'imap_host',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError message={form.errors.imap_host} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="imap_port" required>
                                    Puerto
                                </Label>
                                <Input
                                    id="imap_port"
                                    type="number"
                                    value={form.data.imap_port}
                                    onChange={(e) =>
                                        form.setData(
                                            'imap_port',
                                            Number.parseInt(
                                                e.target.value,
                                                10,
                                            ) || 993,
                                        )
                                    }
                                />
                                <InputError message={form.errors.imap_port} />
                            </div>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="imap_encryption" required>
                                Cifrado
                            </Label>
                            <Select
                                value={form.data.imap_encryption}
                                onValueChange={(v) =>
                                    form.setData(
                                        'imap_encryption',
                                        v as Encryption,
                                    )
                                }
                            >
                                <SelectTrigger id="imap_encryption">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {options.encryptions.map((e) => (
                                        <SelectItem
                                            key={e.value}
                                            value={e.value}
                                        >
                                            {e.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError
                                message={form.errors.imap_encryption}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="imap_username" required>
                                Usuario IMAP
                            </Label>
                            <Input
                                id="imap_username"
                                value={form.data.imap_username}
                                onChange={(e) =>
                                    form.setData(
                                        'imap_username',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.imap_username} />
                        </div>

                        <div className="grid gap-2">
                            <Label
                                htmlFor="imap_password"
                                required={!editing}
                            >
                                {editing
                                    ? 'Nueva contraseña / app password (opcional)'
                                    : 'Contraseña / app password'}
                            </Label>
                            <Input
                                id="imap_password"
                                type="password"
                                autoComplete="off"
                                value={form.data.imap_password}
                                onChange={(e) =>
                                    form.setData(
                                        'imap_password',
                                        e.target.value,
                                    )
                                }
                                placeholder={editing ? '(sin cambios)' : ''}
                            />
                            <InputError message={form.errors.imap_password} />
                            <p className="text-xs text-muted-foreground">
                                La contraseña se almacena cifrada en la base
                                de datos.
                            </p>
                        </div>

                        {editing && (
                            <div className="grid gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={testConnection}
                                >
                                    Probar conexión
                                </Button>
                                {testStatus && (
                                    <p
                                        className={`flex items-center gap-2 text-sm ${
                                            testStatus.ok
                                                ? 'text-success'
                                                : 'text-destructive'
                                        }`}
                                    >
                                        {testStatus.ok ? (
                                            <CheckCircle2
                                                className="size-4"
                                                aria-hidden
                                            />
                                        ) : (
                                            <AlertCircle
                                                className="size-4"
                                                aria-hidden
                                            />
                                        )}
                                        {testStatus.message}
                                    </p>
                                )}
                            </div>
                        )}

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => setOpen(false)}
                                disabled={form.processing}
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                disabled={form.processing}
                            >
                                {editing ? 'Guardar cambios' : 'Crear cuenta'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={Boolean(deleting)}
                onOpenChange={(o) => {
                    if (!o) {
setDeleting(null);
}
                }}
                title="Eliminar cuenta"
                description={
                    <>
                        ¿Eliminar la cuenta{' '}
                        <span className="font-mono">{deleting?.email}</span>?
                        Los emails sincronizados a esta cuenta también se
                        eliminarán.
                    </>
                }
                confirmLabel="Eliminar"
                variant="destructive"
                onConfirm={() => {
                    if (deleting) {
                        deleteForm.delete(
                            `/configuracion/email/cuentas/${deleting.id}`,
                            {
                                preserveScroll: true,
                                onFinish: () => setDeleting(null),
                            },
                        );
                    }
                }}
            />
        </AppLayout>
    );
}
