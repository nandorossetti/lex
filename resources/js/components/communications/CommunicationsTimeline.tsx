import { MessageSquare, Plus } from 'lucide-react';
import { useState } from 'react';

import { CommunicationForm } from '@/components/communications/CommunicationForm';
import { CommunicationTimelineItem } from '@/components/communications/CommunicationTimelineItem';
import { Button } from '@/components/ui/button';
import type {
    CommunicationOptions,
    CommunicationResource,
    CommunicationsTabPermissions,
} from '@/types/communications';
import type { DocumentSummary } from '@/types/documents';

type Props = {
    caseId: number;
    communications: CommunicationResource[];
    options: CommunicationOptions;
    permissions: CommunicationsTabPermissions;
    availableDocuments: DocumentSummary[];
    /** Si el caso está archivado, ocultamos el alta. */
    archived?: boolean;
};

export function CommunicationsTimeline({
    caseId,
    communications,
    options,
    permissions,
    availableDocuments,
    archived = false,
}: Props) {
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState<CommunicationResource | null>(null);

    const openCreate = () => {
        setEditing(null);
        setFormOpen(true);
    };

    const openEdit = (c: CommunicationResource) => {
        setEditing(c);
        setFormOpen(true);
    };

    return (
        <div className="space-y-4">
            <div className="flex items-center justify-between">
                <p className="text-xs text-muted-foreground">
                    {communications.length === 0
                        ? 'Sin comunicaciones registradas. Anota llamadas, emails o reuniones desde el botón superior.'
                        : `${communications.length} comunicación${communications.length === 1 ? '' : 'es'}`}
                </p>
                {permissions.canCreate && !archived && (
                    <Button size="sm" onClick={openCreate}>
                        <Plus className="mr-1 size-4" />
                        Nueva comunicación
                    </Button>
                )}
            </div>

            {communications.length === 0 ? (
                <div className="flex flex-col items-center gap-2 rounded-md border border-dashed py-12 text-center text-muted-foreground">
                    <MessageSquare className="size-6" aria-hidden />
                    <p className="text-sm">
                        Registra llamadas, emails, reuniones y notas para
                        construir el historial del expediente.
                    </p>
                    {permissions.canCreate && !archived && (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={openCreate}
                        >
                            <Plus className="mr-1 size-4" />
                            Registrar la primera
                        </Button>
                    )}
                </div>
            ) : (
                <div className="space-y-3">
                    {communications.map((c) => (
                        <CommunicationTimelineItem
                            key={c.id}
                            communication={c}
                            onEdit={openEdit}
                        />
                    ))}
                </div>
            )}

            {permissions.canCreate && (
                <CommunicationForm
                    open={formOpen}
                    onOpenChange={setFormOpen}
                    caseId={caseId}
                    communication={editing}
                    options={options}
                    availableDocuments={availableDocuments}
                />
            )}
        </div>
    );
}
