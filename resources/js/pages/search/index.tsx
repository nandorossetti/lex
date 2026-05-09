import { Head, Link, router } from '@inertiajs/react';
import { FileText, Gavel, MessageSquare, Search, Users } from 'lucide-react';
import { useState } from 'react';

import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import type { SearchResults } from '@/types/search';

type Props = {
    filters: { q: string };
    results: SearchResults;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Búsqueda', href: '/buscar' }];

export default function SearchIndex({ filters, results }: Props) {
    const [q, setQ] = useState(filters.q ?? '');

    function submit(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get('/buscar', { q }, { preserveState: true, replace: true });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Búsqueda" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="Búsqueda global"
                    description="Localiza expedientes, clientes, documentos y comunicaciones por palabras clave o números."
                />

                <form onSubmit={submit} className="flex max-w-2xl gap-2">
                    <div className="relative flex-1">
                        <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            value={q}
                            onChange={(event) => setQ(event.target.value)}
                            placeholder="Número, cliente, DNI, juzgado, contenido OCR..."
                            className="pl-9"
                            autoFocus
                        />
                    </div>
                    <Button type="submit">Buscar</Button>
                </form>

                {results.total === 0 && filters.q.trim() !== '' && (
                    <p className="text-sm text-muted-foreground">
                        No se han encontrado coincidencias para “{filters.q}”.
                    </p>
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader className="flex flex-row items-center gap-2">
                            <Gavel className="size-4 text-muted-foreground" />
                            <CardTitle>
                                Expedientes ({results.cases.length})
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            {results.cases.length === 0 && (
                                <p className="text-muted-foreground">
                                    Sin coincidencias.
                                </p>
                            )}
                            {results.cases.map((c) => (
                                <Link
                                    key={c.id}
                                    href={`/expedientes/${c.id}`}
                                    className="block rounded-md border p-3 hover:bg-accent"
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <div>
                                            <div className="font-medium">
                                                {c.number} —{' '}
                                                {c.title ?? 'Sin título'}
                                            </div>
                                            {c.client_display_name && (
                                                <div className="text-xs text-muted-foreground">
                                                    {c.client_display_name}
                                                </div>
                                            )}
                                        </div>
                                        <Badge variant="outline">
                                            {c.status}
                                        </Badge>
                                    </div>
                                    {c.snippet && (
                                        <p className="mt-2 text-xs text-muted-foreground">
                                            {c.snippet}
                                        </p>
                                    )}
                                </Link>
                            ))}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center gap-2">
                            <Users className="size-4 text-muted-foreground" />
                            <CardTitle>
                                Clientes ({results.clients.length})
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            {results.clients.length === 0 && (
                                <p className="text-muted-foreground">
                                    Sin coincidencias.
                                </p>
                            )}
                            {results.clients.map((c) => (
                                <Link
                                    key={c.id}
                                    href={`/clientes/${c.id}`}
                                    className="block rounded-md border p-3 hover:bg-accent"
                                >
                                    <div className="font-medium">
                                        {c.display_name}
                                    </div>
                                    <div className="text-xs text-muted-foreground">
                                        {c.type}
                                        {c.document_number_masked
                                            ? ` · ${c.document_number_masked}`
                                            : ''}
                                    </div>
                                </Link>
                            ))}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center gap-2">
                            <FileText className="size-4 text-muted-foreground" />
                            <CardTitle>
                                Documentos ({results.documents.length})
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            {results.documents.length === 0 && (
                                <p className="text-muted-foreground">
                                    Sin coincidencias.
                                </p>
                            )}
                            {results.documents.map((d) => (
                                <Link
                                    key={d.id}
                                    href={`/documentos/${d.id}`}
                                    className="block rounded-md border p-3 hover:bg-accent"
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="font-medium">
                                            {d.title}
                                        </div>
                                        <Badge variant="outline">
                                            {d.document_type}
                                        </Badge>
                                    </div>
                                    {d.case_number && (
                                        <div className="text-xs text-muted-foreground">
                                            Expediente {d.case_number}
                                        </div>
                                    )}
                                    {d.snippet && (
                                        <p className="mt-2 text-xs text-muted-foreground">
                                            {d.snippet}
                                        </p>
                                    )}
                                </Link>
                            ))}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center gap-2">
                            <MessageSquare className="size-4 text-muted-foreground" />
                            <CardTitle>
                                Comunicaciones ({results.communications.length})
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            {results.communications.length === 0 && (
                                <p className="text-muted-foreground">
                                    Sin coincidencias.
                                </p>
                            )}
                            {results.communications.map((c) => (
                                <div
                                    key={c.id}
                                    className="rounded-md border p-3"
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="font-medium">
                                            {c.subject ?? '(sin asunto)'}
                                        </div>
                                        <Badge variant="outline">
                                            {c.type}
                                        </Badge>
                                    </div>
                                    {c.case_number && (
                                        <div className="text-xs text-muted-foreground">
                                            Expediente {c.case_number}
                                        </div>
                                    )}
                                    {c.snippet && (
                                        <p className="mt-2 text-xs text-muted-foreground">
                                            {c.snippet}
                                        </p>
                                    )}
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
