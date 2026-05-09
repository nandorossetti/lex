import { Pencil, Trash2 } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { CasePartyResource, PartyRole } from '@/types/cases';
import type { EnumOption } from '@/types/clients';

type Props = {
    parties: CasePartyResource[];
    roleOptions: EnumOption[];
    onEdit?: (party: CasePartyResource) => void;
    onDelete?: (party: CasePartyResource) => void;
    canManage?: boolean;
};

function findRoleLabel(role: PartyRole, options: EnumOption[]): string {
    return options.find((o) => o.value === role)?.label ?? role;
}

function findRepresentedName(
    representedId: number | null,
    parties: CasePartyResource[],
): string | null {
    if (!representedId) {
        return null;
    }

    const found = parties.find((p) => p.id === representedId);

    return found?.name ?? null;
}

export function CasePartiesTable({
    parties,
    roleOptions,
    onEdit,
    onDelete,
    canManage = false,
}: Props) {
    if (parties.length === 0) {
        return (
            <p className="rounded-md border border-dashed py-8 text-center text-sm text-muted-foreground">
                Aún no se han añadido partes ni profesionales al expediente.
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
                        <TableHead>Documento</TableHead>
                        <TableHead>Email</TableHead>
                        <TableHead>Teléfono</TableHead>
                        <TableHead>Representa a</TableHead>
                        {canManage && (
                            <TableHead className="text-right">
                                Acciones
                            </TableHead>
                        )}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {parties.map((party) => {
                        const representedName = findRepresentedName(
                            party.represented_party_id,
                            parties,
                        );

                        return (
                            <TableRow key={party.id}>
                                <TableCell className="font-medium">
                                    {party.name}
                                </TableCell>
                                <TableCell>
                                    <Badge variant="secondary">
                                        {findRoleLabel(
                                            party.party_type,
                                            roleOptions,
                                        )}
                                    </Badge>
                                </TableCell>
                                <TableCell className="text-sm">
                                    {party.document_number ? (
                                        <span className="inline-flex items-center gap-1">
                                            <Badge variant="outline">
                                                {party.document_type?.toUpperCase() ??
                                                    '—'}
                                            </Badge>
                                            <span className="font-mono text-sm">
                                                {party.document_number}
                                            </span>
                                        </span>
                                    ) : (
                                        <span className="text-muted-foreground">
                                            —
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell className="text-sm">
                                    {party.email ?? (
                                        <span className="text-muted-foreground">
                                            —
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell className="text-sm">
                                    {party.phone ?? (
                                        <span className="text-muted-foreground">
                                            —
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell className="text-sm text-muted-foreground">
                                    {representedName ?? '—'}
                                </TableCell>
                                {canManage && (
                                    <TableCell className="text-right">
                                        <div className="inline-flex items-center gap-1">
                                            {onEdit && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        onEdit(party)
                                                    }
                                                    aria-label={`Editar ${party.name}`}
                                                >
                                                    <Pencil className="h-4 w-4" />
                                                </Button>
                                            )}
                                            {onDelete && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        onDelete(party)
                                                    }
                                                    aria-label={`Eliminar ${party.name}`}
                                                >
                                                    <Trash2 className="h-4 w-4 text-destructive" />
                                                </Button>
                                            )}
                                        </div>
                                    </TableCell>
                                )}
                            </TableRow>
                        );
                    })}
                </TableBody>
            </Table>
        </div>
    );
}
