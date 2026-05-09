import { Star } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { ClientContact } from '@/types/clients';

type Props = {
    contacts: ClientContact[];
};

/**
 * Tabla read-only de contactos asociados a un cliente.
 * El alta/edición inline se aplaza a una ola posterior (Fase 3+).
 */
export function ClientContactsTable({ contacts }: Props) {
    if (contacts.length === 0) {
        return (
            <p className="rounded-md border border-dashed py-8 text-center text-sm text-muted-foreground">
                Este cliente todavía no tiene contactos asociados.
            </p>
        );
    }

    return (
        <div className="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Nombre</TableHead>
                        <TableHead>Rol</TableHead>
                        <TableHead>Teléfono</TableHead>
                        <TableHead>Email</TableHead>
                        <TableHead>Empresa</TableHead>
                        <TableHead className="text-center">Principal</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {contacts.map((contact) => (
                        <TableRow key={contact.id}>
                            <TableCell className="font-medium">
                                {contact.name}
                            </TableCell>
                            <TableCell className="text-sm text-muted-foreground">
                                {contact.role ?? '—'}
                            </TableCell>
                            <TableCell className="text-sm">
                                {contact.phone ?? '—'}
                            </TableCell>
                            <TableCell className="text-sm">
                                {contact.email ?? '—'}
                            </TableCell>
                            <TableCell className="text-sm text-muted-foreground">
                                {contact.company ?? '—'}
                            </TableCell>
                            <TableCell className="text-center">
                                {contact.is_primary ? (
                                    <Badge
                                        variant="secondary"
                                        className="gap-1"
                                    >
                                        <Star className="size-3" />
                                        Principal
                                    </Badge>
                                ) : (
                                    <span className="text-muted-foreground">
                                        —
                                    </span>
                                )}
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}
