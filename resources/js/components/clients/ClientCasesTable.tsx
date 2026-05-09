import { FolderOpen } from 'lucide-react';

import { Card, CardContent } from '@/components/ui/card';

/**
 * Stub para la futura tabla de expedientes vinculados al cliente.
 * Se cableará al backend cuando se cierre la Fase 3 (Expedientes).
 */
export function ClientCasesTable() {
    return (
        <Card>
            <CardContent className="flex flex-col items-center gap-2 py-10 text-center text-sm text-muted-foreground">
                <FolderOpen className="size-8" aria-hidden />
                <p>
                    Los expedientes vinculados a este cliente aparecerán aquí
                    cuando se cierre la Fase 3.
                </p>
            </CardContent>
        </Card>
    );
}
