import { Link } from '@inertiajs/react';
import { Archive, Calendar, FileText, User } from 'lucide-react';

import { CasePriorityBadge } from '@/components/cases/CasePriorityBadge';
import { CaseStatusBadge } from '@/components/cases/CaseStatusBadge';
import { ConfidentialityBadge } from '@/components/cases/ConfidentialityBadge';
import { Card, CardContent } from '@/components/ui/card';
import type { CaseResource } from '@/types/cases';

type Props = {
    legalCase: CaseResource;
    legalAreaLabel?: string;
};

function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    try {
        return new Date(value).toLocaleDateString('es-ES');
    } catch {
        return value;
    }
}

export function CaseSummaryCard({ legalCase, legalAreaLabel }: Props) {
    return (
        <Card>
            <CardContent className="grid gap-4 pt-6 md:grid-cols-[1.4fr_1fr_1fr]">
                {/* Identidad y badges */}
                <div className="space-y-2">
                    <p className="font-mono text-xs text-muted-foreground uppercase">
                        {legalCase.number}
                        {legalCase.legacy_number && (
                            <span className="ml-2 inline-flex items-center rounded bg-muted px-1.5 py-0.5 text-[10px]">
                                Legado: {legalCase.legacy_number}
                            </span>
                        )}
                    </p>
                    <h2 className="text-xl leading-tight font-semibold">
                        {legalCase.title}
                    </h2>
                    <div className="flex flex-wrap items-center gap-2 pt-1">
                        <CaseStatusBadge status={legalCase.status} />
                        <CasePriorityBadge priority={legalCase.priority} />
                        <ConfidentialityBadge
                            level={legalCase.confidentiality_level}
                        />
                        {legalAreaLabel && (
                            <span className="inline-flex items-center rounded-md border border-input px-2 py-0.5 text-xs font-medium text-foreground">
                                <FileText className="mr-1 size-3" aria-hidden />
                                {legalAreaLabel}
                            </span>
                        )}
                    </div>
                </div>

                {/* Cliente y responsable */}
                <div className="space-y-3">
                    <Field label="Cliente" icon={<User className="size-3" />}>
                        {legalCase.client ? (
                            <Link
                                href={`/clientes/${legalCase.client.id}`}
                                className="font-medium hover:underline"
                            >
                                {legalCase.client.display_name ?? '—'}
                            </Link>
                        ) : (
                            <span className="text-muted-foreground">—</span>
                        )}
                    </Field>
                    <Field label="Responsable">
                        {legalCase.responsible ? (
                            <span>{legalCase.responsible.name}</span>
                        ) : (
                            <span className="text-muted-foreground">
                                Sin asignar
                            </span>
                        )}
                    </Field>
                </div>

                {/* Fechas */}
                <div className="space-y-3">
                    <Field
                        label="Apertura"
                        icon={<Calendar className="size-3" />}
                    >
                        {formatDate(legalCase.opened_at)}
                    </Field>
                    {legalCase.closed_at && (
                        <Field label="Cierre">
                            {formatDate(legalCase.closed_at)}
                        </Field>
                    )}
                    {legalCase.archived_at && (
                        <Field
                            label="Archivado"
                            icon={<Archive className="size-3" />}
                        >
                            {formatDate(legalCase.archived_at)}
                        </Field>
                    )}
                </div>
            </CardContent>
        </Card>
    );
}

function Field({
    label,
    icon,
    children,
}: {
    label: string;
    icon?: React.ReactNode;
    children: React.ReactNode;
}) {
    return (
        <div>
            <p className="mb-0.5 inline-flex items-center gap-1 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {icon}
                {label}
            </p>
            <div className="text-sm">{children}</div>
        </div>
    );
}
