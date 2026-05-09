import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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

type AuditLogRow = {
    id: number;
    action: string;
    entity_type: string | null;
    entity_id: number | null;
    user: { id: number; name: string; email: string } | null;
    ip_address: string | null;
    metadata: Record<string, unknown> | null;
    old_values: Record<string, unknown> | null;
    new_values: Record<string, unknown> | null;
    created_at: string;
};

type Paginated<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
};

type Props = {
    logs: Paginated<AuditLogRow>;
    action_labels: Record<string, string>;
    filters: {
        action?: string;
        user_id?: string;
        entity_type?: string;
        from?: string;
        to?: string;
    };
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Configuración', href: '/configuracion/auditoria' },
    { title: 'Auditoría', href: '/configuracion/auditoria' },
];

export default function AuditIndex({ logs, action_labels, filters }: Props) {
    const [actionFilter, setActionFilter] = useState(filters.action ?? '');
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');

    const apply = () => {
        router.get(
            '/configuracion/auditoria',
            {
                action: actionFilter || undefined,
                from: from || undefined,
                to: to || undefined,
            },
            { preserveScroll: true, preserveState: true },
        );
    };

    const reset = () => {
        setActionFilter('');
        setFrom('');
        setTo('');
        router.get('/configuracion/auditoria');
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Auditoría" />

            <div className="flex flex-col gap-6 p-3 lg:p-6">
                <Heading
                    title="Auditoría"
                    description="Registro inmutable de acciones críticas. Filtra por acción, usuario y rango de fechas."
                />

                <div className="grid gap-4 md:grid-cols-4">
                    <div className="grid gap-1.5">
                        <Label htmlFor="filter-action">Acción</Label>
                        <Select
                            value={actionFilter || 'all'}
                            onValueChange={(v) =>
                                setActionFilter(v === 'all' ? '' : v)
                            }
                        >
                            <SelectTrigger id="filter-action">
                                <SelectValue placeholder="Todas" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Todas</SelectItem>
                                {Object.entries(action_labels).map(
                                    ([value, label]) => (
                                        <SelectItem key={value} value={value}>
                                            {label}
                                        </SelectItem>
                                    ),
                                )}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="filter-from">Desde</Label>
                        <Input
                            id="filter-from"
                            type="date"
                            value={from}
                            onChange={(e) => setFrom(e.target.value)}
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="filter-to">Hasta</Label>
                        <Input
                            id="filter-to"
                            type="date"
                            value={to}
                            onChange={(e) => setTo(e.target.value)}
                        />
                    </div>
                    <div className="flex items-end gap-2">
                        <Button onClick={apply}>Aplicar</Button>
                        <Button variant="outline" onClick={reset}>
                            Reiniciar
                        </Button>
                    </div>
                </div>

                <div className="rounded-md border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Fecha</TableHead>
                                <TableHead>Acción</TableHead>
                                <TableHead>Usuario</TableHead>
                                <TableHead>Entidad</TableHead>
                                <TableHead>IP</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {logs.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={5}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        Sin registros para los filtros
                                        aplicados.
                                    </TableCell>
                                </TableRow>
                            )}
                            {logs.data.map((log) => (
                                <TableRow key={log.id}>
                                    <TableCell className="text-sm">
                                        {new Date(
                                            log.created_at,
                                        ).toLocaleString('es-ES')}
                                    </TableCell>
                                    <TableCell>
                                        <Badge
                                            variant="outline"
                                            className="font-mono text-xs"
                                        >
                                            {action_labels[log.action] ??
                                                log.action}
                                        </Badge>
                                    </TableCell>
                                    <TableCell className="text-sm">
                                        {log.user ? (
                                            <span>
                                                {log.user.name}
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    · {log.user.email}
                                                </span>
                                            </span>
                                        ) : (
                                            <span className="text-muted-foreground">
                                                —
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="font-mono text-sm">
                                        {log.entity_type
                                            ? `${log.entity_type.split('\\').pop()}#${log.entity_id ?? '?'}`
                                            : '—'}
                                    </TableCell>
                                    <TableCell className="text-sm text-muted-foreground">
                                        {log.ip_address ?? '—'}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                {logs.last_page > 1 && (
                    <div className="flex flex-wrap items-center gap-1">
                        {logs.links.map((link, i) => (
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
        </AppLayout>
    );
}
