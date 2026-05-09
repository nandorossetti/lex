import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, ListChecks } from 'lucide-react';
import { useMemo, useState } from 'react';

import Heading from '@/components/heading';
import { ImportStepper } from '@/components/Imports/ImportStepper';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Sheet,
    SheetContent,
    SheetDescription,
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
import type { BreadcrumbItem } from '@/types';
import type { ImportRow, ImportSummary } from '@/types/imports';

type Props = {
    import: ImportSummary;
    rows: ImportRow[];
};

export default function ImportShow({ import: imp, rows }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Importaciones', href: '/importaciones' },
        { title: `#${imp.id}`, href: `/importaciones/${imp.id}` },
    ];

    const [errorsSheetOpen, setErrorsSheetOpen] = useState(false);

    const errorRows = useMemo(
        () => rows.filter((r) => r.errors && Object.keys(r.errors).length > 0),
        [rows],
    );

    function execute() {
        router.post(`/importaciones/${imp.id}/ejecutar`);
    }

    const canExecute = imp.status === 'validated' && imp.valid_rows > 0;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Importación #${imp.id}`} />
            <div className="flex flex-col gap-4 p-4 md:p-6">
                <Heading
                    title={imp.filename}
                    description={`Importación #${imp.id} — ${imp.type}`}
                />

                <Card>
                    <CardContent className="grid gap-4 pt-6">
                        <ImportStepper
                            status={imp.status}
                            errorRows={imp.error_rows}
                        />

                        <div className="grid grid-cols-1 gap-4 text-sm md:grid-cols-4">
                            <Stat label="Estado">
                                <Badge variant="outline">{imp.status}</Badge>
                            </Stat>
                            <Stat label="Total filas" value={imp.total_rows} />
                            <Stat
                                label="Válidas"
                                value={imp.valid_rows}
                                tone="success"
                            />
                            <Stat
                                label="Con errores"
                                value={imp.error_rows}
                                tone={imp.error_rows > 0 ? 'danger' : 'muted'}
                            />
                        </div>

                        <div className="flex flex-wrap items-center justify-end gap-2">
                            {imp.error_rows > 0 && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setErrorsSheetOpen(true)}
                                >
                                    <AlertTriangle
                                        className="mr-1 size-4"
                                        aria-hidden
                                    />
                                    Revisar errores ({imp.error_rows})
                                </Button>
                            )}
                            {canExecute && (
                                <Button onClick={execute}>
                                    Ejecutar importación
                                </Button>
                            )}
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <ListChecks className="size-4" aria-hidden />
                            Filas
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>#</TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead>Cliente</TableHead>
                                    <TableHead>DNI/NIF</TableHead>
                                    <TableHead>Errores</TableHead>
                                    <TableHead>Entidad</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.map((row) => {
                                    const raw = row.raw_data as Record<
                                        string,
                                        string
                                    >;

                                    return (
                                        <TableRow key={row.id}>
                                            <TableCell className="font-mono text-sm tabular-nums">
                                                {row.row_number}
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant="outline">
                                                    {row.status}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="max-w-[24ch] truncate">
                                                {raw.nombre} {raw.apellidos}{' '}
                                                {raw.cliente}
                                            </TableCell>
                                            <TableCell className="font-mono text-sm">
                                                {raw.dni_nif}
                                            </TableCell>
                                            <TableCell className="max-w-[32ch] truncate text-xs text-warning">
                                                {row.errors
                                                    ? Object.entries(row.errors)
                                                          .map(
                                                              ([k, v]) =>
                                                                  `${k}: ${v}`,
                                                          )
                                                          .join(' · ')
                                                    : '—'}
                                            </TableCell>
                                            <TableCell>
                                                {row.created_entity_id ? (
                                                    <Link
                                                        href={`/expedientes/${row.created_entity_id}`}
                                                        className="text-sm text-primary underline-offset-4 hover:underline"
                                                    >
                                                        Ver #
                                                        {row.created_entity_id}
                                                    </Link>
                                                ) : (
                                                    '—'
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                                {rows.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={6}
                                            className="py-8 text-center text-sm text-muted-foreground"
                                        >
                                            Aún no hay filas procesadas. Las
                                            filas del CSV aparecerán aquí tras
                                            la validación.
                                        </TableCell>
                                    </TableRow>
                                )}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>

            <Sheet open={errorsSheetOpen} onOpenChange={setErrorsSheetOpen}>
                <SheetContent side="right" className="w-full sm:max-w-2xl">
                    <SheetHeader>
                        <SheetTitle>
                            Filas con errores ({errorRows.length})
                        </SheetTitle>
                        <SheetDescription>
                            Revisa los errores antes de ejecutar la importación.
                            Las filas válidas se procesarán igualmente.
                        </SheetDescription>
                    </SheetHeader>

                    <div className="overflow-auto px-4">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>#</TableHead>
                                    <TableHead>Errores</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {errorRows.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell className="font-mono text-sm tabular-nums">
                                            {row.row_number}
                                        </TableCell>
                                        <TableCell className="text-xs">
                                            <ul className="space-y-1">
                                                {row.errors &&
                                                    Object.entries(
                                                        row.errors,
                                                    ).map(([k, v]) => (
                                                        <li
                                                            key={k}
                                                            className="text-warning"
                                                        >
                                                            <span className="font-medium">
                                                                {k}:
                                                            </span>{' '}
                                                            {v}
                                                        </li>
                                                    ))}
                                            </ul>
                                        </TableCell>
                                    </TableRow>
                                ))}
                                {errorRows.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={2}
                                            className="py-6 text-center text-sm text-muted-foreground"
                                        >
                                            Sin errores.
                                        </TableCell>
                                    </TableRow>
                                )}
                            </TableBody>
                        </Table>
                    </div>
                </SheetContent>
            </Sheet>
        </AppLayout>
    );
}

function Stat({
    label,
    value,
    tone,
    children,
}: {
    label: string;
    value?: number | string;
    tone?: 'success' | 'danger' | 'muted';
    children?: React.ReactNode;
}) {
    const toneClass =
        tone === 'success'
            ? 'text-success  '
            : tone === 'danger'
              ? 'text-destructive  '
              : tone === 'muted'
                ? 'text-muted-foreground'
                : '';

    return (
        <div>
            <p className="text-xs text-muted-foreground">{label}</p>
            {children ? (
                children
            ) : (
                <p
                    className={`text-lg font-semibold tabular-nums ${toneClass}`}
                >
                    {value}
                </p>
            )}
        </div>
    );
}
