import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Archive,
    ArrowLeft,
    CalendarDays,
    History,
    ListChecks,
    Pencil,
    Plus,
} from 'lucide-react';
import { useMemo, useState } from 'react';

import { CasePartiesTable } from '@/components/cases/CasePartiesTable';
import { CasePartyForm } from '@/components/cases/CasePartyForm';
import { CaseSummaryCard } from '@/components/cases/CaseSummaryCard';
import {
    CaseTimeline
    
} from '@/components/cases/CaseTimeline';
import type {CaseTimelineItem} from '@/components/cases/CaseTimeline';
import { ProceedingForm } from '@/components/cases/ProceedingForm';
import { CommunicationsTimeline } from '@/components/communications/CommunicationsTimeline';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DocumentsList } from '@/components/documents/DocumentsList';
import { CaseBalanceTable } from '@/components/finance/CaseBalanceTable';
import { ExpenseForm } from '@/components/finance/ExpenseForm';
import { FinancialSummaryCard } from '@/components/finance/FinancialSummaryCard';
import { PaymentForm } from '@/components/finance/PaymentForm';
import { ProvisionForm } from '@/components/finance/ProvisionForm';
import Heading from '@/components/heading';
import { TaskPriorityBadge } from '@/components/Tasks/TaskPriorityBadge';
import { TaskStatusBadge } from '@/components/Tasks/TaskStatusBadge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { usePermissions } from '@/hooks/use-permissions';
import AppLayout from '@/layouts/app-layout';
import { buildDocumentOptions } from '@/lib/document-options';
import type { BreadcrumbItem } from '@/types';
import type { AgendaEvent } from '@/types/calendar';
import type {
    CasePartyResource,
    CasePermissions,
    CaseResource,
    CaseShowOptions,
    ProceedingResource,
} from '@/types/cases';
import type { EnumOption } from '@/types/clients';
import type { CommunicationResource } from '@/types/communications';
import type { DocumentSummary } from '@/types/documents';
import type { CaseEconomy, InvoiceStatus } from '@/types/finance';
import type { TaskRow } from '@/types/tasks';

type CaseAuditLogEntry = {
    id: number;
    action: string;
    created_at: string | null;
    ip_address: string | null;
    user: { id: number; name: string } | null;
};

type Props = {
    case: CaseResource;
    parties: CasePartyResource[];
    proceedings: ProceedingResource[];
    permissions: CasePermissions;
    options: CaseShowOptions;
    documents?: DocumentSummary[];
    communications?: CommunicationResource[];
    case_events?: AgendaEvent[];
    case_tasks?: TaskRow[];
    case_audit_log?: CaseAuditLogEntry[];
    economy?: CaseEconomy | null;
    timeline?: CaseTimelineItem[];
};

function findLabel(value: string, options: EnumOption[]): string {
    return options.find((o) => o.value === value)?.label ?? value;
}

function formatDate(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    try {
        return new Date(value).toLocaleDateString('es-ES');
    } catch {
        return value;
    }
}

export default function CasesShow({
    case: legalCase,
    parties,
    proceedings,
    permissions,
    options,
    documents = [],
    communications = [],
    case_events = [],
    case_tasks = [],
    case_audit_log = [],
    economy = null,
    timeline = [],
}: Props) {
    const { can } = usePermissions();
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Expedientes', href: '/expedientes' },
        {
            title: `${legalCase.number} · ${legalCase.title}`,
            href: `/expedientes/${legalCase.id}`,
        },
    ];

    const legalAreaLabel = useMemo(
        () => findLabel(legalCase.legal_area, options.legal_areas),
        [legalCase.legal_area, options.legal_areas],
    );

    // ----- Partes (sheet alta/edición + dialog confirmación borrado) -----
    const [partySheetOpen, setPartySheetOpen] = useState(false);
    const [editingParty, setEditingParty] = useState<CasePartyResource | null>(
        null,
    );

    const openCreateParty = () => {
        setEditingParty(null);
        setPartySheetOpen(true);
    };

    const openEditParty = (party: CasePartyResource) => {
        setEditingParty(party);
        setPartySheetOpen(true);
    };

    const [partyToDelete, setPartyToDelete] =
        useState<CasePartyResource | null>(null);

    const handleDeleteParty = (party: CasePartyResource) => {
        setPartyToDelete(party);
    };

    const confirmDeleteParty = () => {
        if (!partyToDelete) {
            return;
        }

        router.delete(
            `/expedientes/${legalCase.id}/partes/${partyToDelete.id}`,
            {
                preserveScroll: true,
                onFinish: () => setPartyToDelete(null),
            },
        );
    };

    // ----- Procedimientos -----
    const [proceedingSheetOpen, setProceedingSheetOpen] = useState(false);
    const [editingProceeding, setEditingProceeding] =
        useState<ProceedingResource | null>(null);

    const openCreateProceeding = () => {
        setEditingProceeding(null);
        setProceedingSheetOpen(true);
    };

    const openEditProceeding = (p: ProceedingResource) => {
        setEditingProceeding(p);
        setProceedingSheetOpen(true);
    };

    // ----- Finance forms (sheets) -----
    const [provisionOpen, setProvisionOpen] = useState(false);
    const [paymentOpen, setPaymentOpen] = useState(false);
    const [expenseOpen, setExpenseOpen] = useState(false);

    // Facturas pendientes (emitidas) para vincular pagos.
    const pendingInvoices = useMemo(
        () =>
            (economy?.invoices ?? []).filter(
                (i) => (i.status as InvoiceStatus) === 'emitida',
            ),
        [economy],
    );

    // ----- Archive dialog -----
    const [archiveOpen, setArchiveOpen] = useState(false);
    const archiveForm = useForm({ reason: '' });

    const submitArchive = (e: React.FormEvent) => {
        e.preventDefault();
        archiveForm.post(`/expedientes/${legalCase.id}/archivar`, {
            preserveScroll: true,
            onSuccess: () => {
                setArchiveOpen(false);
                archiveForm.reset();
            },
        });
    };

    const isArchived = Boolean(legalCase.archived_at);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Expediente ${legalCase.number}`} />

            <div className="flex flex-col gap-6 p-3 lg:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title={legalCase.title}
                        description={`Expediente ${legalCase.number}${
                            legalCase.legacy_number
                                ? ` · Legado ${legalCase.legacy_number}`
                                : ''
                        }`}
                    />
                    <div className="flex items-center gap-2">
                        <Button variant="outline" asChild>
                            <Link href="/expedientes">
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Volver al listado
                            </Link>
                        </Button>
                        {permissions.canEdit && !isArchived && (
                            <Button asChild>
                                <Link
                                    href={`/expedientes/${legalCase.id}/editar`}
                                >
                                    <Pencil className="mr-2 h-4 w-4" />
                                    Editar
                                </Link>
                            </Button>
                        )}
                        {permissions.canArchive && !isArchived && (
                            <Button
                                variant="outline"
                                onClick={() => setArchiveOpen(true)}
                            >
                                <Archive className="mr-2 h-4 w-4" />
                                Archivar
                            </Button>
                        )}
                    </div>
                </div>

                <CaseSummaryCard
                    legalCase={legalCase}
                    legalAreaLabel={legalAreaLabel}
                />

                {/* Tabs: orden por mental model del abogado al abrir el
                    expediente — qué es, quién está implicado, en qué fase
                    judicial, qué tengo que hacer, material disponible,
                    economía, historial.

                    Full-width en desktop con `flex-1` por TabsTrigger;
                    scroll horizontal en mobile si no caben. Sin iconos
                    para evitar el AI tell de cada-tab-con-icono. */}
                <Tabs defaultValue="summary" className="gap-4">
                    <TabsList className="flex h-auto w-full justify-start overflow-x-auto rounded-md p-1">
                        <TabsTrigger
                            value="summary"
                            className="min-w-fit flex-1"
                        >
                            Resumen
                        </TabsTrigger>
                        <TabsTrigger
                            value="timeline"
                            className="min-w-fit flex-1"
                        >
                            Timeline
                            {timeline.length > 0 && (
                                <span className="ml-1.5 text-muted-foreground">
                                    {timeline.length}
                                </span>
                            )}
                        </TabsTrigger>
                        <TabsTrigger
                            value="parties"
                            className="min-w-fit flex-1"
                        >
                            Partes
                            {parties.length > 0 && (
                                <span className="ml-1.5 text-muted-foreground">
                                    {parties.length}
                                </span>
                            )}
                        </TabsTrigger>
                        <TabsTrigger
                            value="proceedings"
                            className="min-w-fit flex-1"
                        >
                            Procedimiento
                            {proceedings.length > 0 && (
                                <span className="ml-1.5 text-muted-foreground">
                                    {proceedings.length}
                                </span>
                            )}
                        </TabsTrigger>
                        <TabsTrigger
                            value="calendar"
                            className="min-w-fit flex-1"
                        >
                            Agenda
                            {case_events.length > 0 && (
                                <span className="ml-1.5 text-muted-foreground">
                                    {case_events.length}
                                </span>
                            )}
                        </TabsTrigger>
                        <TabsTrigger value="tasks" className="min-w-fit flex-1">
                            Tareas
                            {case_tasks.length > 0 && (
                                <span className="ml-1.5 text-muted-foreground">
                                    {case_tasks.length}
                                </span>
                            )}
                        </TabsTrigger>
                        <TabsTrigger
                            value="documents"
                            className="min-w-fit flex-1"
                        >
                            Documentos
                            {documents.length > 0 && (
                                <span className="ml-1.5 text-muted-foreground">
                                    {documents.length}
                                </span>
                            )}
                        </TabsTrigger>
                        <TabsTrigger
                            value="communications"
                            className="min-w-fit flex-1"
                        >
                            Comunicaciones
                            {communications.length > 0 && (
                                <span className="ml-1.5 text-muted-foreground">
                                    {communications.length}
                                </span>
                            )}
                        </TabsTrigger>
                        {permissions.canViewFinance && (
                            <TabsTrigger
                                value="finance"
                                className="min-w-fit flex-1"
                            >
                                Economía
                            </TabsTrigger>
                        )}
                        <TabsTrigger
                            value="history"
                            className="min-w-fit flex-1"
                        >
                            Historial
                        </TabsTrigger>
                    </TabsList>

                    {/* RESUMEN: bloques separados con sentido editorial.
                        - Información general: hechos esenciales (asunto,
                          materia, fechas) — escaneable de un vistazo.
                        - Descripción del asunto: texto libre del expediente.
                        - Notas internas: visualmente distinto (tono más
                          operativo, "para nosotros") sobre fondo muted. */}
                    <TabsContent value="summary" className="space-y-6 pt-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Información general
                                </CardTitle>
                                <CardDescription>
                                    Datos esenciales del expediente.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                                <Field label="Materia">{legalAreaLabel}</Field>
                                <Field label="Fecha de apertura">
                                    {formatDate(legalCase.opened_at)}
                                </Field>
                                {legalCase.closed_at && (
                                    <Field label="Fecha de cierre">
                                        {formatDate(legalCase.closed_at)}
                                    </Field>
                                )}
                                {legalCase.archived_at && (
                                    <Field label="Archivado">
                                        {formatDate(legalCase.archived_at)}
                                    </Field>
                                )}
                                {legalCase.subject && (
                                    <div className="md:col-span-2 lg:col-span-3">
                                        <Field label="Asunto detallado">
                                            {legalCase.subject}
                                        </Field>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {legalCase.description && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Descripción del asunto
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <p className="text-sm leading-relaxed whitespace-pre-line">
                                        {legalCase.description}
                                    </p>
                                </CardContent>
                            </Card>
                        )}

                        {legalCase.notes && (
                            <Card className="border-warning/40 bg-warning/10">
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Notas internas
                                    </CardTitle>
                                    <CardDescription>
                                        Visibles solo para el equipo del
                                        despacho. No salen en exportaciones al
                                        cliente.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <p className="text-sm leading-relaxed whitespace-pre-line">
                                        {legalCase.notes}
                                    </p>
                                </CardContent>
                            </Card>
                        )}
                    </TabsContent>

                    {/* TIMELINE: línea de tiempo unificada con todo lo que
                        ha pasado en el expediente (documentos, agenda,
                        tareas, comunicaciones, hitos procesales y, si
                        procede, movimientos económicos). Pensada para
                        responder "qué ha pasado y cuándo" sin saltar entre
                        pestañas. */}
                    <TabsContent value="timeline" className="pt-4">
                        <CaseTimeline items={timeline} />
                    </TabsContent>

                    {/* PARTES */}
                    <TabsContent value="parties" className="space-y-4 pt-4">
                        {permissions.canEdit && !isArchived && (
                            <div className="flex justify-end">
                                <Button onClick={openCreateParty} size="sm">
                                    <Plus className="mr-1 size-4" />
                                    Añadir parte
                                </Button>
                            </div>
                        )}
                        <CasePartiesTable
                            parties={parties}
                            roleOptions={options.party_roles}
                            canManage={permissions.canEdit && !isArchived}
                            onEdit={openEditParty}
                            onDelete={handleDeleteParty}
                        />
                    </TabsContent>

                    {/* PROCEDIMIENTOS */}
                    <TabsContent value="proceedings" className="space-y-4 pt-4">
                        {permissions.canEdit && !isArchived && (
                            <div className="flex justify-end">
                                <Button
                                    onClick={openCreateProceeding}
                                    size="sm"
                                >
                                    <Plus className="mr-1 size-4" />
                                    Nuevo procedimiento
                                </Button>
                            </div>
                        )}
                        {proceedings.length === 0 ? (
                            <p className="rounded-md border border-dashed py-8 text-center text-sm text-muted-foreground">
                                Aún no se ha registrado ningún procedimiento
                                judicial para este expediente.
                            </p>
                        ) : (
                            <div className="grid gap-3">
                                {proceedings.map((p) => (
                                    <Card key={p.id}>
                                        <CardContent className="grid gap-3 pt-6 md:grid-cols-[1.5fr_1fr_auto]">
                                            <div>
                                                <p className="text-sm font-semibold">
                                                    {p.court?.name ??
                                                        'Juzgado sin asignar'}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {[
                                                        p.procedure_type,
                                                        p.jurisdiction
                                                            ? findLabel(
                                                                  p.jurisdiction,
                                                                  options.jurisdictions,
                                                              )
                                                            : null,
                                                        p.phase
                                                            ? findLabel(
                                                                  p.phase,
                                                                  options.proceeding_phases,
                                                              )
                                                            : null,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </p>
                                                {(p.procedure_number ||
                                                    p.autos_number) && (
                                                    <p className="mt-1 font-mono text-sm">
                                                        {p.procedure_number &&
                                                            `Proc. ${p.procedure_number}`}
                                                        {p.procedure_number &&
                                                            p.autos_number &&
                                                            ' · '}
                                                        {p.autos_number &&
                                                            `Autos ${p.autos_number}`}
                                                    </p>
                                                )}
                                            </div>
                                            <div className="space-y-1 text-xs">
                                                {p.admission_date && (
                                                    <p>
                                                        <span className="font-medium text-muted-foreground uppercase">
                                                            Admisión:
                                                        </span>{' '}
                                                        {formatDate(
                                                            p.admission_date,
                                                        )}
                                                    </p>
                                                )}
                                                {p.trial_date && (
                                                    <p>
                                                        <span className="font-medium text-muted-foreground uppercase">
                                                            Juicio:
                                                        </span>{' '}
                                                        {formatDate(
                                                            p.trial_date,
                                                        )}
                                                    </p>
                                                )}
                                                {p.judgment_date && (
                                                    <p>
                                                        <span className="font-medium text-muted-foreground uppercase">
                                                            Sentencia:
                                                        </span>{' '}
                                                        {formatDate(
                                                            p.judgment_date,
                                                        )}
                                                    </p>
                                                )}
                                                {p.apud_acta_required && (
                                                    <p className="text-warning">
                                                        Apud acta requerido
                                                    </p>
                                                )}
                                            </div>
                                            {permissions.canEdit &&
                                                !isArchived && (
                                                    <div className="flex items-start justify-end">
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                openEditProceeding(
                                                                    p,
                                                                )
                                                            }
                                                        >
                                                            <Pencil className="mr-1 h-4 w-4" />
                                                            Editar
                                                        </Button>
                                                    </div>
                                                )}
                                        </CardContent>
                                    </Card>
                                ))}
                            </div>
                        )}
                    </TabsContent>

                    <TabsContent value="documents" className="pt-4">
                        <DocumentsList
                            caseId={legalCase.id}
                            documents={documents}
                            options={buildDocumentOptions(
                                {
                                    confidentiality_levels:
                                        options.confidentiality_levels,
                                },
                                options.confidentiality_levels,
                            )}
                            permissions={{
                                canUpload:
                                    can('documents.upload') &&
                                    Boolean(permissions.canEdit),
                            }}
                            archived={isArchived}
                        />
                    </TabsContent>
                    <TabsContent value="communications" className="pt-4">
                        <CommunicationsTimeline
                            caseId={legalCase.id}
                            communications={communications}
                            options={{
                                communication_types:
                                    options.communication_types ?? [],
                                communication_directions:
                                    options.communication_directions ?? [],
                                communication_visibilities:
                                    options.communication_visibilities ?? [],
                            }}
                            permissions={{
                                canCreate: Boolean(
                                    permissions.canCreateCommunications,
                                ),
                            }}
                            availableDocuments={documents}
                            archived={isArchived}
                        />
                    </TabsContent>
                    <TabsContent value="calendar" className="pt-4">
                        <CaseEventsTab events={case_events} />
                    </TabsContent>
                    <TabsContent value="tasks" className="pt-4">
                        <CaseTasksTab tasks={case_tasks} />
                    </TabsContent>
                    <TabsContent value="finance" className="pt-4">
                        {permissions.canViewFinance && economy ? (
                            <div className="space-y-4">
                                {permissions.canManageFinance &&
                                    !isArchived && (
                                        <div className="flex flex-wrap items-center justify-end gap-2">
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    setProvisionOpen(true)
                                                }
                                            >
                                                <Plus className="mr-1 size-4" />
                                                Provisión
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    setPaymentOpen(true)
                                                }
                                            >
                                                <Plus className="mr-1 size-4" />
                                                Pago
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    setExpenseOpen(true)
                                                }
                                            >
                                                <Plus className="mr-1 size-4" />
                                                Gasto
                                            </Button>
                                        </div>
                                    )}
                                <FinancialSummaryCard
                                    balance={economy.balance}
                                />
                                <CaseBalanceTable
                                    provisions={economy.provisions}
                                    payments={economy.payments}
                                    expenses={economy.expenses}
                                    invoices={economy.invoices}
                                    options={{
                                        provision_statuses:
                                            options.provision_statuses ?? [],
                                        payment_methods:
                                            options.payment_methods ?? [],
                                        expense_types:
                                            options.expense_types ?? [],
                                        invoice_statuses:
                                            options.invoice_statuses ?? [],
                                    }}
                                />
                            </div>
                        ) : (
                            <div className="rounded-md border border-dashed py-8 text-center text-sm text-muted-foreground">
                                <p>
                                    No tienes permiso para consultar la
                                    información económica del expediente.
                                </p>
                            </div>
                        )}
                    </TabsContent>
                    <TabsContent value="history" className="pt-4">
                        <CaseHistoryTab
                            entries={case_audit_log}
                            canViewAudit={can('audit.view')}
                        />
                    </TabsContent>
                </Tabs>
            </div>

            {permissions.canEdit && (
                <CasePartyForm
                    open={partySheetOpen}
                    onOpenChange={setPartySheetOpen}
                    caseId={legalCase.id}
                    party={editingParty}
                    existingParties={parties}
                    roleOptions={options.party_roles}
                />
            )}

            {permissions.canEdit && (
                <ProceedingForm
                    open={proceedingSheetOpen}
                    onOpenChange={setProceedingSheetOpen}
                    caseId={legalCase.id}
                    proceeding={editingProceeding}
                    jurisdictionOptions={options.jurisdictions}
                    phaseOptions={options.proceeding_phases}
                />
            )}

            {permissions.canManageFinance && (
                <ProvisionForm
                    open={provisionOpen}
                    onOpenChange={setProvisionOpen}
                    caseId={legalCase.id}
                    paymentMethods={options.payment_methods ?? []}
                />
            )}

            {permissions.canManageFinance && (
                <PaymentForm
                    open={paymentOpen}
                    onOpenChange={setPaymentOpen}
                    caseId={legalCase.id}
                    paymentMethods={options.payment_methods ?? []}
                    pendingInvoices={pendingInvoices}
                />
            )}

            {permissions.canManageFinance && (
                <ExpenseForm
                    open={expenseOpen}
                    onOpenChange={setExpenseOpen}
                    caseId={legalCase.id}
                    expenseTypes={options.expense_types ?? []}
                />
            )}

            <Dialog open={archiveOpen} onOpenChange={setArchiveOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Archivar expediente</DialogTitle>
                        <DialogDescription>
                            Una vez archivado no podrá modificarse. Indica el
                            motivo: quedará registrado en la auditoría.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitArchive} className="grid gap-3">
                        <Label htmlFor="archive_reason" required>
                            Motivo
                        </Label>
                        <Textarea
                            id="archive_reason"
                            rows={4}
                            className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                            value={archiveForm.data.reason}
                            onChange={(e) =>
                                archiveForm.setData('reason', e.target.value)
                            }
                            required
                            maxLength={500}
                            placeholder="p.ej. asunto cerrado por sentencia firme y consentida"
                        />
                        {archiveForm.errors.reason && (
                            <p className="text-sm text-destructive">
                                {archiveForm.errors.reason}
                            </p>
                        )}
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setArchiveOpen(false)}
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                disabled={archiveForm.processing}
                            >
                                Archivar expediente
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={partyToDelete !== null}
                onOpenChange={(o) => {
                    if (!o) {
                        setPartyToDelete(null);
                    }
                }}
                title="Eliminar parte"
                description={
                    partyToDelete
                        ? `Vas a eliminar a "${partyToDelete.name}" del expediente.`
                        : ''
                }
                confirmLabel="Eliminar"
                variant="destructive"
                onConfirm={confirmDeleteParty}
            />
        </AppLayout>
    );
}

function Field({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div>
            <p className="mb-0.5 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {label}
            </p>
            <div className="text-sm">{children}</div>
        </div>
    );
}

function formatDateTime(value: string | null): string {
    if (!value) {
        return '—';
    }

    try {
        return new Date(value).toLocaleString('es-ES', {
            dateStyle: 'medium',
            timeStyle: 'short',
        });
    } catch {
        return value;
    }
}

function CaseEventsTab({ events }: { events: AgendaEvent[] }) {
    // `now` se inicializa una sola vez al montar el componente. No se actualiza
    // si se queda mucho tiempo abierto: es aceptable para esta vista (basta con
    // recargar). Usamos `useState(initializer)` para que React Compiler no lo
    // marque como llamada impura en render.
    const [now] = useState<number>(() => Date.now());

    const { upcoming, past } = useMemo(
        () => ({
            upcoming: events.filter(
                (e) => e.starts_at && new Date(e.starts_at).getTime() >= now,
            ),
            past: events.filter(
                (e) => !e.starts_at || new Date(e.starts_at).getTime() < now,
            ),
        }),
        [events, now],
    );

    if (events.length === 0) {
        return (
            <div className="rounded-md border border-dashed py-12 text-center text-sm text-muted-foreground">
                <CalendarDays className="mx-auto mb-2 size-6" aria-hidden />
                <p>
                    Sin eventos en este expediente. Programa juicios, vistas o
                    reuniones desde la pestaña Agenda del expediente.
                </p>
            </div>
        );
    }

    return (
        <div className="space-y-4">
            <div>
                <h3 className="mb-2 text-sm font-semibold">
                    Próximos ({upcoming.length})
                </h3>
                {upcoming.length === 0 ? (
                    <p className="rounded-md border border-dashed py-4 text-center text-xs text-muted-foreground">
                        Sin eventos próximos.
                    </p>
                ) : (
                    <div className="grid gap-2">
                        {upcoming.map((e) => (
                            <EventCard key={e.id} event={e} highlight />
                        ))}
                    </div>
                )}
            </div>

            {past.length > 0 && (
                <div>
                    <h3 className="mb-2 text-sm font-semibold text-muted-foreground">
                        Pasados ({past.length})
                    </h3>
                    <div className="grid gap-2">
                        {past.map((e) => (
                            <EventCard key={e.id} event={e} highlight={false} />
                        ))}
                    </div>
                </div>
            )}
        </div>
    );
}

function EventCard({
    event,
    highlight,
}: {
    event: AgendaEvent;
    highlight: boolean;
}) {
    return (
        <div
            className={
                highlight
                    ? 'flex flex-wrap items-center justify-between gap-2 rounded-md border border-l-4 border-l-primary bg-card p-3 text-sm shadow-xs'
                    : 'flex flex-wrap items-center justify-between gap-2 rounded-md border bg-muted/40 p-3 text-sm'
            }
        >
            <div className="min-w-0 flex-1">
                <p className="truncate font-medium">{event.title}</p>
                <p className="text-xs text-muted-foreground">
                    {formatDateTime(event.starts_at)}
                    {event.location ? ` · ${event.location}` : ''}
                </p>
            </div>
            <div className="flex flex-wrap items-center gap-2">
                <Badge variant="outline">{event.type_label}</Badge>
                <Badge variant="secondary">{event.status_label}</Badge>
                {event.responsible && (
                    <span className="text-xs text-muted-foreground">
                        {event.responsible.name}
                    </span>
                )}
            </div>
        </div>
    );
}

function CaseTasksTab({ tasks }: { tasks: TaskRow[] }) {
    if (tasks.length === 0) {
        return (
            <div className="rounded-md border border-dashed py-12 text-center text-sm text-muted-foreground">
                <ListChecks className="mx-auto mb-2 size-6" aria-hidden />
                <p>
                    Sin tareas en este expediente. Crea una con responsable y
                    vencimiento para no perder plazos.
                </p>
            </div>
        );
    }

    return (
        <div className="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Vence</TableHead>
                        <TableHead>Asunto</TableHead>
                        <TableHead>Responsable</TableHead>
                        <TableHead>Prioridad</TableHead>
                        <TableHead>Estado</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {tasks.map((t) => (
                        <TableRow key={t.id}>
                            <TableCell className="text-sm whitespace-nowrap">
                                {t.due_at
                                    ? new Date(t.due_at).toLocaleDateString(
                                          'es-ES',
                                      )
                                    : '—'}
                            </TableCell>
                            <TableCell className="text-sm">
                                <span className="line-clamp-2">{t.title}</span>
                            </TableCell>
                            <TableCell className="text-sm">
                                {t.assignee?.name ?? '—'}
                            </TableCell>
                            <TableCell>
                                <TaskPriorityBadge
                                    priority={t.priority}
                                    label={t.priority_label}
                                />
                            </TableCell>
                            <TableCell>
                                <TaskStatusBadge
                                    status={t.status}
                                    label={t.status_label}
                                />
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}

function CaseHistoryTab({
    entries,
    canViewAudit,
}: {
    entries: CaseAuditLogEntry[];
    canViewAudit: boolean;
}) {
    if (!canViewAudit && entries.length === 0) {
        return (
            <div className="rounded-md border border-dashed py-12 text-center text-sm text-muted-foreground">
                <History className="mx-auto mb-2 size-6" aria-hidden />
                <p>No tienes permiso para consultar el historial.</p>
            </div>
        );
    }

    if (entries.length === 0) {
        return (
            <div className="rounded-md border border-dashed py-12 text-center text-sm text-muted-foreground">
                <History className="mx-auto mb-2 size-6" aria-hidden />
                <p>
                    Aún sin entradas de auditoría. Las acciones realizadas sobre
                    este expediente se registrarán aquí automáticamente.
                </p>
            </div>
        );
    }

    return (
        <ul className="space-y-2">
            {entries.map((e) => (
                <li
                    key={e.id}
                    className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-3 text-sm"
                >
                    <div className="min-w-0 flex-1">
                        <p className="font-mono text-sm">{e.action}</p>
                        <p className="text-xs text-muted-foreground">
                            {e.user?.name ?? 'Sistema'}
                            {e.ip_address ? ` · ${e.ip_address}` : ''}
                        </p>
                    </div>
                    <span className="font-mono text-sm whitespace-nowrap text-muted-foreground">
                        {formatDateTime(e.created_at)}
                    </span>
                </li>
            ))}
        </ul>
    );
}
