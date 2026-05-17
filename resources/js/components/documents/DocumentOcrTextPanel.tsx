import { ChevronDown, ChevronUp, FileText } from 'lucide-react';
import { useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import type { OcrStatus } from '@/types/documents';

type Props = {
    ocrStatus: OcrStatus;
    ocrText: string | null | undefined;
};

const PREVIEW_LIMIT = 1200;

/**
 * Muestra el texto extraído por el analyzer IA. Se renderiza solo si
 * el OCR ha terminado (`done`) y hay texto real. Por defecto enseña
 * los primeros 1.200 caracteres con un botón "Ver completo" para
 * desplegar el resto — los documentos largos no inundan la página.
 */
export function DocumentOcrTextPanel({ ocrStatus, ocrText }: Props) {
    const [expanded, setExpanded] = useState(false);

    if (ocrStatus !== 'done') {
        return null;
    }

    if (!ocrText || ocrText.trim().length === 0) {
        return null;
    }

    const isLong = ocrText.length > PREVIEW_LIMIT;
    const visible = isLong && !expanded ? ocrText.slice(0, PREVIEW_LIMIT) : ocrText;

    return (
        <Card>
            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                <CardTitle className="flex items-center gap-2 text-base">
                    <FileText
                        className="size-4 text-muted-foreground"
                        aria-hidden
                    />
                    Texto extraído
                    <Badge variant="outline" className="ml-1">
                        {ocrText.length.toLocaleString('es-ES')} caracteres
                    </Badge>
                </CardTitle>
                {isLong && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => setExpanded((p) => !p)}
                    >
                        {expanded ? (
                            <>
                                <ChevronUp
                                    className="mr-1 size-4"
                                    aria-hidden
                                />
                                Plegar
                            </>
                        ) : (
                            <>
                                <ChevronDown
                                    className="mr-1 size-4"
                                    aria-hidden
                                />
                                Ver completo
                            </>
                        )}
                    </Button>
                )}
            </CardHeader>
            <CardContent>
                <pre className="max-h-[400px] overflow-auto rounded-md border bg-muted/40 p-3 text-xs leading-relaxed whitespace-pre-wrap break-words">
                    {visible}
                    {isLong && !expanded && '…'}
                </pre>
            </CardContent>
        </Card>
    );
}
