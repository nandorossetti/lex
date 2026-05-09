import { Head, Link, router } from '@inertiajs/react';
import { Upload } from 'lucide-react';
import { useRef, useState } from 'react';

import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
import type { ImportSummary } from '@/types/imports';

type Props = {
    imports: ImportSummary[];
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Importaciones', href: '/importaciones' },
];

export default function ImportsIndex({ imports }: Props) {
    const inputRef = useRef<HTMLInputElement>(null);
    const [type, setType] = useState<'clients_cases' | 'clients'>(
        'clients_cases',
    );

    function submit(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const form = event.currentTarget;
        const data = new FormData(form);
        router.post('/importaciones', data, {
            forceFormData: true,
            preserveScroll: true,
        });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Importaciones" />
            <div className="flex flex-col gap-6 p-3 lg:p-6">
                <Heading
                    title="Importaciones"
                    description="Migración progresiva desde expedientes físicos. Solo administradores."
                />

                <Card className="max-w-2xl">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Upload className="size-4" />
                            Subir CSV
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-3">
                            <div className="grid gap-1.5">
                                <Label htmlFor="type">Plantilla</Label>
                                <Select
                                    value={type}
                                    onValueChange={(v) =>
                                        setType(v as typeof type)
                                    }
                                >
                                    <SelectTrigger id="type">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="clients_cases">
                                            Clientes y expedientes
                                        </SelectItem>
                                        <SelectItem value="clients">
                                            Solo clientes
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <input type="hidden" name="type" value={type} />
                            </div>
                            <div>
                                <Label htmlFor="file">Fichero</Label>
                                <Input
                                    id="file"
                                    name="file"
                                    type="file"
                                    accept=".csv,text/csv"
                                    ref={inputRef}
                                />
                            </div>
                            <Button type="submit">Subir</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Histórico</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>ID</TableHead>
                                    <TableHead>Fichero</TableHead>
                                    <TableHead>Tipo</TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead>Filas</TableHead>
                                    <TableHead></TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {imports.map((it) => (
                                    <TableRow key={it.id}>
                                        <TableCell>#{it.id}</TableCell>
                                        <TableCell>{it.filename}</TableCell>
                                        <TableCell>{it.type}</TableCell>
                                        <TableCell>
                                            <Badge variant="outline">
                                                {it.status}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
                                            {it.valid_rows} / {it.total_rows} (
                                            {it.error_rows} errores)
                                        </TableCell>
                                        <TableCell>
                                            <Link
                                                href={`/importaciones/${it.id}`}
                                                className="text-sm underline"
                                            >
                                                Ver
                                            </Link>
                                        </TableCell>
                                    </TableRow>
                                ))}
                                {imports.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={6}
                                            className="py-6 text-center text-sm text-muted-foreground"
                                        >
                                            Aún no hay importaciones. Sube un
                                            CSV con la plantilla de arriba para
                                            empezar.
                                        </TableCell>
                                    </TableRow>
                                )}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
