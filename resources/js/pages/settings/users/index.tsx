import { Head, Link, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { RoleBadge } from '@/components/role-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, RoleName } from '@/types';

type UserRow = {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    last_login_at: string | null;
    roles: { id: number; name: RoleName }[];
};

type Paginated<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
};

type Props = {
    users: Paginated<UserRow>;
    available_roles: string[];
    role_labels: Record<string, string>;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Configuración', href: '/configuracion/usuarios' },
    { title: 'Usuarios', href: '/configuracion/usuarios' },
];

export default function UsersIndex({
    users,
    available_roles,
    role_labels,
}: Props) {
    const [editing, setEditing] = useState<UserRow | null>(null);
    const [creating, setCreating] = useState(false);

    const handleDelete = (user: UserRow) => {
        if (!confirm(`¿Seguro que quieres eliminar a ${user.name}?`)) {
            return;
        }

        router.delete(`/configuracion/usuarios/${user.id}`, {
            preserveScroll: true,
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Gestión de usuarios" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex items-start justify-between">
                    <Heading
                        title="Usuarios"
                        description="Gestiona los usuarios internos del despacho, roles y estado de actividad."
                    />
                    <Button onClick={() => setCreating(true)}>
                        <Plus className="mr-2 h-4 w-4" />
                        Nuevo usuario
                    </Button>
                </div>

                <div className="rounded-md border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Nombre</TableHead>
                                <TableHead>Email</TableHead>
                                <TableHead>Roles</TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead>Último acceso</TableHead>
                                <TableHead className="text-right">
                                    Acciones
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {users.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={6}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        Sin usuarios.
                                    </TableCell>
                                </TableRow>
                            )}
                            {users.data.map((user) => (
                                <TableRow key={user.id}>
                                    <TableCell className="font-medium">
                                        {user.name}
                                    </TableCell>
                                    <TableCell>{user.email}</TableCell>
                                    <TableCell>
                                        <div className="flex flex-wrap gap-1">
                                            {user.roles.map((r) => (
                                                <RoleBadge
                                                    key={r.id}
                                                    role={r.name}
                                                />
                                            ))}
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        {user.is_active ? (
                                            <span className="text-sm text-green-600">
                                                Activo
                                            </span>
                                        ) : (
                                            <span className="text-sm text-muted-foreground">
                                                Inactivo
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-sm text-muted-foreground">
                                        {user.last_login_at
                                            ? new Date(
                                                  user.last_login_at,
                                              ).toLocaleString('es-ES')
                                            : '—'}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => setEditing(user)}
                                            aria-label="Editar"
                                        >
                                            <Pencil className="h-4 w-4" />
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => handleDelete(user)}
                                            aria-label="Eliminar"
                                        >
                                            <Trash2 className="h-4 w-4" />
                                        </Button>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                {users.last_page > 1 && (
                    <div className="flex flex-wrap items-center gap-1">
                        {users.links.map((link, i) => (
                            <Button
                                key={i}
                                variant={link.active ? 'default' : 'outline'}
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
                )}
            </div>

            <UserFormSheet
                open={creating}
                onOpenChange={setCreating}
                mode="create"
                availableRoles={available_roles}
                roleLabels={role_labels}
            />
            <UserFormSheet
                open={editing !== null}
                onOpenChange={(o) => !o && setEditing(null)}
                mode="edit"
                user={editing}
                availableRoles={available_roles}
                roleLabels={role_labels}
            />
        </AppLayout>
    );
}

type FormProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    mode: 'create' | 'edit';
    user?: UserRow | null;
    availableRoles: string[];
    roleLabels: Record<string, string>;
};

function UserFormSheet({
    open,
    onOpenChange,
    mode,
    user,
    availableRoles,
    roleLabels,
}: FormProps) {
    const form = useForm<{
        name: string;
        email: string;
        password: string;
        is_active: boolean;
        roles: string[];
    }>({
        name: user?.name ?? '',
        email: user?.email ?? '',
        password: '',
        is_active: user?.is_active ?? true,
        roles: user?.roles.map((r) => r.name as string) ?? [],
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const onSuccess = () => {
            form.reset();
            onOpenChange(false);
        };

        if (mode === 'create') {
            form.post('/configuracion/usuarios', {
                onSuccess,
                preserveScroll: true,
            });
        } else if (user) {
            form.put(`/configuracion/usuarios/${user.id}`, {
                onSuccess,
                preserveScroll: true,
            });
        }
    };

    const toggleRole = (role: string) => {
        const next = form.data.roles.includes(role)
            ? form.data.roles.filter((r) => r !== role)
            : [...form.data.roles, role];
        form.setData('roles', next);
    };

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent className="sm:max-w-xl">
                <SheetHeader>
                    <SheetTitle>
                        {mode === 'create' ? 'Nuevo usuario' : 'Editar usuario'}
                    </SheetTitle>
                    <SheetDescription>
                        {mode === 'create'
                            ? 'Crea un usuario interno y asígnale uno o más roles.'
                            : 'Actualiza datos, roles y estado de actividad.'}
                    </SheetDescription>
                </SheetHeader>

                <form onSubmit={submit} className="space-y-5 px-4 py-4">
                    <div className="grid gap-2">
                        <Label htmlFor="name">Nombre</Label>
                        <Input
                            id="name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            required
                        />
                        <InputError message={form.errors.name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="email">Email</Label>
                        <Input
                            id="email"
                            type="email"
                            value={form.data.email}
                            onChange={(e) =>
                                form.setData('email', e.target.value)
                            }
                            required
                        />
                        <InputError message={form.errors.email} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="password">
                            Contraseña
                            {mode === 'edit' &&
                                ' (dejar vacío para no cambiar)'}
                        </Label>
                        <Input
                            id="password"
                            type="password"
                            value={form.data.password}
                            onChange={(e) =>
                                form.setData('password', e.target.value)
                            }
                            required={mode === 'create'}
                        />
                        <InputError message={form.errors.password} />
                    </div>

                    <div className="space-y-2">
                        <Label>Roles</Label>
                        <div className="grid gap-2">
                            {availableRoles.map((role) => (
                                <label
                                    key={role}
                                    className="flex cursor-pointer items-center gap-2"
                                >
                                    <Checkbox
                                        checked={form.data.roles.includes(role)}
                                        onCheckedChange={() => toggleRole(role)}
                                    />
                                    <span className="text-sm">
                                        {roleLabels[role] ?? role}
                                    </span>
                                </label>
                            ))}
                        </div>
                        <InputError message={form.errors.roles} />
                    </div>

                    <label className="flex cursor-pointer items-center gap-2">
                        <Checkbox
                            checked={form.data.is_active}
                            onCheckedChange={(checked) =>
                                form.setData('is_active', Boolean(checked))
                            }
                        />
                        <span className="text-sm">Usuario activo</span>
                    </label>
                    <InputError message={form.errors.is_active} />

                    <SheetFooter>
                        <Button type="submit" disabled={form.processing}>
                            {mode === 'create'
                                ? 'Crear usuario'
                                : 'Guardar cambios'}
                        </Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>
    );
}
