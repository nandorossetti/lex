<?php

namespace App\Http\Controllers\Cases;

use App\Enums\AuditAction;
use App\Enums\CasePriority;
use App\Enums\CaseStatus;
use App\Enums\CommunicationDirection;
use App\Enums\CommunicationType;
use App\Enums\CommunicationVisibility;
use App\Enums\ConfidentialityLevel;
use App\Enums\DocumentStatus;
use App\Enums\DocumentTypeEnum;
use App\Enums\EventType;
use App\Enums\ExpenseType;
use App\Enums\InvoiceStatus;
use App\Enums\Jurisdiction;
use App\Enums\LegalArea;
use App\Enums\OcrStatus;
use App\Enums\PartyRole;
use App\Enums\PaymentMethod;
use App\Enums\ProceedingPhase;
use App\Enums\ProvisionStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CaseParty;
use App\Models\Communication;
use App\Models\Document;
use App\Models\Event;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\LegalCase;
use App\Models\Payment;
use App\Models\Proceeding;
use App\Models\Provision;
use App\Models\Task;
use App\Models\User;
use App\Services\Cases\CaseAccessGuard;
use App\Services\Finance\FinanceCalculator;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ShowController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly FinanceCalculator $financeCalculator,
        private readonly CaseAccessGuard $accessGuard,
    ) {}

    public function __invoke(Request $request, LegalCase $case): Response|RedirectResponse
    {
        Gate::authorize('view', $case);

        // Hard-gate: si el expediente es "especialmente protegido" y la
        // sesión actual no lo tiene desbloqueado, redirige al form de
        // contraseña. Esto protege todos los datos del expediente
        // (vista, partes, documentos, comunicaciones, finanzas) ya que
        // todos se sirven desde este controller.
        if ($this->accessGuard->requiresUnlock($case, $request)) {
            return redirect()->route('cases.unlock.show', $case);
        }

        // Refresca el TTL del unlock con cada vista.
        $this->accessGuard->touch($case, $request);

        $user = $request->user();
        $canViewFinance = $user !== null && $user->can('finance.view');

        $relations = [
            'client',
            'responsible',
            'parties.represented',
            'parties.client',
            'proceedings.court',
            'documents' => fn ($q) => $q->latest('created_at'),
            'documents.uploader',
            'communications' => fn ($q) => $q->latest('occurred_at'),
            'communications.user',
            'communications.contact',
            'communications.attachments',
            // Fase 6: agenda y tareas del expediente.
            'events' => fn ($q) => $q->orderBy('starts_at'),
            'events.responsible',
            'tasks' => fn ($q) => $q->orderByRaw('due_at IS NULL ASC')->orderBy('due_at'),
            'tasks.assignee',
        ];

        if ($canViewFinance) {
            $relations = array_merge($relations, [
                'provisions' => fn ($q) => $q->latest('requested_at')->latest('id'),
                'payments' => fn ($q) => $q->latest('paid_at')->latest('id'),
                'expenses' => fn ($q) => $q->latest('expense_date')->latest('id'),
                'invoices' => fn ($q) => $q->latest('issued_at')->latest('id'),
            ]);
        }

        $case->load($relations);

        // Auditoría: solo cuando la confidencialidad es muy_confidencial o
        // especialmente_protegido. El usuario que llega aquí ya pasó la policy.
        $level = $case->confidentiality_level instanceof ConfidentialityLevel
            ? $case->confidentiality_level
            : ConfidentialityLevel::tryFrom((string) $case->confidentiality_level);

        if ($level !== null && $level->isAtLeast(ConfidentialityLevel::MuyConfidencial)) {
            $this->audit->record(
                AuditAction::CaseViewedSensitive,
                $case,
                [],
                [],
                ['confidentiality_level' => $level->value],
                $request->user()?->getKey(),
            );
        }

        $economy = $canViewFinance ? [
            'balance' => $this->financeCalculator->caseBalance($case)->toArray(),
            'provisions' => $case->provisions->map(fn (Provision $p) => $this->presentProvision($p))->all(),
            'payments' => $case->payments->map(fn (Payment $p) => $this->presentPayment($p))->all(),
            'expenses' => $case->expenses->map(fn (Expense $e) => $this->presentExpense($e))->all(),
            'invoices' => $case->invoices->map(fn (Invoice $i) => $this->presentInvoice($i))->all(),
        ] : null;

        return Inertia::render('cases/show', [
            'case' => $this->present($case),
            'parties' => $case->parties->map(fn (CaseParty $p) => [
                'id' => $p->id,
                'party_type' => $p->party_type instanceof PartyRole ? $p->party_type->value : $p->party_type,
                'name' => $p->name,
                'document_type' => $p->document_type,
                'document_number' => $p->document_number,
                'phone' => $p->phone,
                'email' => $p->email,
                'address' => $p->address,
                'represented_party_id' => $p->represented_party_id,
                'client_id' => $p->client_id,
                'contact_id' => $p->contact_id,
            ])->all(),
            'proceedings' => $case->proceedings->map(fn (Proceeding $pr) => [
                'id' => $pr->id,
                'court' => $pr->court ? [
                    'id' => $pr->court->id,
                    'name' => $pr->court->name,
                    'city' => $pr->court->city,
                ] : null,
                'jurisdiction' => $pr->jurisdiction?->value,
                'procedure_type' => $pr->procedure_type,
                'procedure_number' => $pr->procedure_number,
                'autos_number' => $pr->autos_number,
                'phase' => $pr->phase?->value,
                'admission_date' => optional($pr->admission_date)->toDateString(),
                'trial_date' => optional($pr->trial_date)->toDateString(),
                'judgment_date' => optional($pr->judgment_date)->toDateString(),
                'apud_acta_required' => (bool) $pr->apud_acta_required,
            ])->all(),
            'permissions' => [
                'canEdit' => $user !== null && $user->can('update', $case),
                'canArchive' => $user !== null && $user->can('archive', $case),
                'canDelete' => $user !== null && $user->can('delete', $case),
                'canViewSensitive' => $user !== null && $user->can('cases.viewSensitive'),
                'canCreateCommunications' => $user !== null && $user->can('create', [Communication::class, $case]),
                'canViewFinance' => $canViewFinance,
                'canManageFinance' => $user !== null && $user->can('finance.update'),
                'canIssueInvoice' => $user !== null && $user->can('finance.issueInvoice'),
                'canCancelInvoice' => $user !== null && $user->can('finance.cancelInvoice'),
            ],
            'options' => [
                'legal_areas' => array_map(fn (LegalArea $a) => ['value' => $a->value, 'label' => $a->label()], LegalArea::cases()),
                'statuses' => array_map(fn (CaseStatus $s) => ['value' => $s->value, 'label' => $s->label()], CaseStatus::cases()),
                'priorities' => array_map(fn (CasePriority $p) => ['value' => $p->value, 'label' => $p->label()], CasePriority::cases()),
                'confidentiality_levels' => array_map(fn (ConfidentialityLevel $c) => ['value' => $c->value, 'label' => $c->label()], ConfidentialityLevel::cases()),
                'party_roles' => array_map(fn (PartyRole $r) => ['value' => $r->value, 'label' => $r->label()], PartyRole::cases()),
                'jurisdictions' => array_map(fn (Jurisdiction $j) => ['value' => $j->value, 'label' => $j->label()], Jurisdiction::cases()),
                'proceeding_phases' => array_map(fn (ProceedingPhase $p) => ['value' => $p->value, 'label' => $p->label()], ProceedingPhase::cases()),
                'document_types' => array_map(fn (DocumentTypeEnum $t) => ['value' => $t->value, 'label' => $t->label()], DocumentTypeEnum::cases()),
                'document_statuses' => array_map(fn (DocumentStatus $s) => ['value' => $s->value, 'label' => $s->label()], DocumentStatus::cases()),
                'ocr_statuses' => array_map(fn (OcrStatus $o) => ['value' => $o->value, 'label' => $o->label()], OcrStatus::cases()),
                'communication_types' => array_map(fn (CommunicationType $t) => ['value' => $t->value, 'label' => $t->label()], CommunicationType::cases()),
                'communication_directions' => array_map(fn (CommunicationDirection $d) => ['value' => $d->value, 'label' => $d->label()], CommunicationDirection::cases()),
                'communication_visibilities' => array_map(fn (CommunicationVisibility $v) => ['value' => $v->value, 'label' => $v->label()], CommunicationVisibility::cases()),
                'provision_statuses' => array_map(fn (ProvisionStatus $s) => ['value' => $s->value, 'label' => $s->label()], ProvisionStatus::cases()),
                'payment_methods' => array_map(fn (PaymentMethod $m) => ['value' => $m->value, 'label' => $m->label()], PaymentMethod::cases()),
                'expense_types' => array_map(fn (ExpenseType $t) => ['value' => $t->value, 'label' => $t->label()], ExpenseType::cases()),
                'invoice_statuses' => array_map(fn (InvoiceStatus $s) => ['value' => $s->value, 'label' => $s->label()], InvoiceStatus::cases()),
            ],
            'documents' => $case->documents->map(fn (Document $d) => $this->presentDocumentSummary($d, $user))->all(),
            'communications' => $case->communications
                ->filter(fn (Communication $c) => $user !== null && $user->can('view', $c))
                ->values()
                ->map(fn (Communication $c) => $this->presentCommunication($c, $user))
                ->all(),
            // Pestaña Agenda del expediente: eventos vinculados.
            'case_events' => $case->events->map(fn (Event $e) => $this->presentEvent($e))->all(),
            // Pestaña Tareas del expediente.
            'case_tasks' => $case->tasks->map(fn (Task $t) => $this->presentTask($t))->all(),
            // Pestaña Historial: solo si el usuario puede ver auditoría.
            'case_audit_log' => $user !== null && $user->can('audit.view')
                ? $this->loadAuditLog($case)
                : [],
            // Sección económica: estricta filtración por permiso. Roles sin
            // `finance.view` reciben null y el frontend NO la renderiza.
            'economy' => $economy,
            // Pestaña Timeline: vista unificada cronológica de todas las
            // actuaciones del expediente. Agrega eventos ya cargados
            // (no hace queries extra) y los ordena desc por fecha.
            'timeline' => $this->buildTimeline($case, $user, $canViewFinance),
        ]);
    }

    /**
     * Construye un feed cronológico unificado del expediente: apertura,
     * documentos, comunicaciones, eventos de agenda, tareas, hitos
     * procesales y movimientos económicos (si el usuario puede verlos).
     *
     * Cada item lleva un `type` consistente para que el frontend
     * decida icono/color, y un `href` opcional para navegar al detalle.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildTimeline(LegalCase $case, ?User $user, bool $canViewFinance): array
    {
        $items = [];

        // Apertura del expediente.
        $items[] = [
            'id' => 'case-opened:'.$case->id,
            'type' => 'case_opened',
            'occurred_at' => optional($case->opened_at ?? $case->created_at)->toIso8601String(),
            'title' => 'Expediente abierto',
            'description' => $case->title ?? null,
            'actor' => $case->responsible ? ['id' => $case->responsible->id, 'name' => $case->responsible->name] : null,
            'href' => null,
        ];

        if ($case->closed_at !== null) {
            $items[] = [
                'id' => 'case-closed:'.$case->id,
                'type' => 'case_closed',
                'occurred_at' => $case->closed_at->toIso8601String(),
                'title' => 'Expediente cerrado',
                'description' => null,
                'actor' => null,
                'href' => null,
            ];
        }

        if ($case->archived_at !== null) {
            $items[] = [
                'id' => 'case-archived:'.$case->id,
                'type' => 'case_archived',
                'occurred_at' => $case->archived_at->toIso8601String(),
                'title' => 'Expediente archivado',
                'description' => null,
                'actor' => null,
                'href' => null,
            ];
        }

        // Procedimientos: cada hito procesal (admisión, vista, sentencia).
        foreach ($case->proceedings as $pr) {
            /** @var Proceeding $pr */
            $courtName = $pr->court?->name;

            if ($pr->admission_date !== null) {
                $items[] = [
                    'id' => 'proc-admission:'.$pr->id,
                    'type' => 'proceeding_admission',
                    'occurred_at' => $pr->admission_date->toIso8601String(),
                    'title' => 'Admisión a trámite',
                    'description' => $pr->procedure_number
                        ? sprintf('%s · %s', $pr->procedure_number, $courtName ?? '—')
                        : $courtName,
                    'actor' => null,
                    'href' => null,
                ];
            }

            if ($pr->trial_date !== null) {
                $items[] = [
                    'id' => 'proc-trial:'.$pr->id,
                    'type' => 'proceeding_trial',
                    'occurred_at' => $pr->trial_date->toIso8601String(),
                    'title' => 'Vista / juicio señalado',
                    'description' => $pr->procedure_number
                        ? sprintf('%s · %s', $pr->procedure_number, $courtName ?? '—')
                        : $courtName,
                    'actor' => null,
                    'href' => null,
                ];
            }

            if ($pr->judgment_date !== null) {
                $items[] = [
                    'id' => 'proc-judgment:'.$pr->id,
                    'type' => 'proceeding_judgment',
                    'occurred_at' => $pr->judgment_date->toIso8601String(),
                    'title' => 'Sentencia / resolución',
                    'description' => $pr->procedure_number
                        ? sprintf('%s · %s', $pr->procedure_number, $courtName ?? '—')
                        : $courtName,
                    'actor' => null,
                    'href' => null,
                ];
            }
        }

        // Documentos (usamos document_date si existe, si no created_at).
        foreach ($case->documents as $d) {
            /** @var Document $d */
            if ($user !== null && ! $user->can('view', $d)) {
                continue;
            }
            $when = $d->document_date ?? $d->created_at;
            $items[] = [
                'id' => 'doc:'.$d->id,
                'type' => 'document',
                'occurred_at' => optional($when)->toIso8601String(),
                'title' => $d->title,
                'description' => $d->summary ?? $d->original_filename,
                'mime_type' => $d->mime_type,
                'document_type' => $d->document_type instanceof DocumentTypeEnum
                    ? $d->document_type->label()
                    : (string) $d->document_type,
                'actor' => $d->uploader ? ['id' => $d->uploader->id, 'name' => $d->uploader->name] : null,
                'href' => '/documentos/'.$d->id,
            ];
        }

        // Comunicaciones (timeline interno por excelencia).
        foreach ($case->communications as $c) {
            /** @var Communication $c */
            if ($user !== null && ! $user->can('view', $c)) {
                continue;
            }
            $items[] = [
                'id' => 'comm:'.$c->id,
                'type' => 'communication',
                'occurred_at' => optional($c->occurred_at)->toIso8601String(),
                'title' => $c->subject ?? '(sin asunto)',
                'description' => $c->summary !== null
                    ? mb_substr((string) $c->summary, 0, 280)
                    : null,
                'communication_type' => $c->type instanceof CommunicationType
                    ? $c->type->label()
                    : (string) $c->type,
                'direction' => $c->direction instanceof CommunicationDirection
                    ? $c->direction->value
                    : (string) $c->direction,
                'actor' => $c->user ? ['id' => $c->user->id, 'name' => $c->user->name] : null,
                'href' => null,
            ];
        }

        // Eventos de agenda vinculados al expediente.
        foreach ($case->events as $e) {
            /** @var Event $e */
            $items[] = [
                'id' => 'event:'.$e->id,
                'type' => 'event',
                'occurred_at' => optional($e->starts_at)->toIso8601String(),
                'title' => $e->title,
                'description' => $e->description ?? $e->location ?? null,
                'event_type' => $e->type instanceof EventType
                    ? $e->type->label()
                    : (string) $e->type,
                'actor' => $e->responsible ? ['id' => $e->responsible->id, 'name' => $e->responsible->name] : null,
                'href' => null,
            ];
        }

        // Tareas: una entrada por creación y otra por completada (si lo está).
        foreach ($case->tasks as $t) {
            /** @var Task $t */
            $items[] = [
                'id' => 'task-created:'.$t->id,
                'type' => 'task_created',
                'occurred_at' => optional($t->created_at)->toIso8601String(),
                'title' => 'Tarea creada: '.$t->title,
                'description' => $t->due_at !== null
                    ? 'Vence el '.$t->due_at->isoFormat('D MMM YYYY')
                    : null,
                'actor' => $t->assignee ? ['id' => $t->assignee->id, 'name' => $t->assignee->name] : null,
                'href' => null,
            ];

            if ($t->completed_at !== null) {
                $items[] = [
                    'id' => 'task-completed:'.$t->id,
                    'type' => 'task_completed',
                    'occurred_at' => $t->completed_at->toIso8601String(),
                    'title' => 'Tarea completada: '.$t->title,
                    'description' => null,
                    'actor' => $t->assignee ? ['id' => $t->assignee->id, 'name' => $t->assignee->name] : null,
                    'href' => null,
                ];
            }
        }

        // Económico: solo si canViewFinance. No filtramos por usuario
        // adicional porque las relaciones solo se cargan en ese caso.
        if ($canViewFinance) {
            foreach ($case->provisions ?? [] as $p) {
                /** @var Provision $p */
                $items[] = [
                    'id' => 'prov:'.$p->id,
                    'type' => 'provision',
                    'occurred_at' => optional($p->requested_at ?? $p->created_at)->toIso8601String(),
                    'title' => 'Provisión solicitada',
                    'description' => $p->concept ?? null,
                    'amount' => (string) $p->requested_amount,
                    'actor' => null,
                    'href' => null,
                ];
            }

            foreach ($case->payments ?? [] as $p) {
                /** @var Payment $p */
                $items[] = [
                    'id' => 'pay:'.$p->id,
                    'type' => 'payment',
                    'occurred_at' => optional($p->paid_at ?? $p->created_at)->toIso8601String(),
                    'title' => 'Pago recibido',
                    'description' => $p->concept ?? null,
                    'amount' => (string) $p->amount,
                    'actor' => null,
                    'href' => null,
                ];
            }

            foreach ($case->expenses ?? [] as $e) {
                /** @var Expense $e */
                $items[] = [
                    'id' => 'exp:'.$e->id,
                    'type' => 'expense',
                    'occurred_at' => optional($e->expense_date ?? $e->created_at)->toIso8601String(),
                    'title' => 'Gasto registrado',
                    'description' => $e->concept ?? null,
                    'amount' => (string) $e->amount,
                    'actor' => null,
                    'href' => null,
                ];
            }

            foreach ($case->invoices ?? [] as $inv) {
                /** @var Invoice $inv */
                $items[] = [
                    'id' => 'inv:'.$inv->id,
                    'type' => 'invoice',
                    'occurred_at' => optional($inv->issued_at ?? $inv->created_at)->toIso8601String(),
                    'title' => 'Factura '.($inv->invoice_number ?? '#'.$inv->id),
                    'description' => null,
                    'amount' => (string) $inv->total_amount,
                    'actor' => null,
                    'href' => '/facturas/'.$inv->id,
                ];
            }
        }

        // Orden cronológico descendente (más reciente arriba). Items sin
        // fecha se descartan: no aportan nada en una timeline.
        $items = array_values(array_filter(
            $items,
            fn (array $i) => ! empty($i['occurred_at']),
        ));

        usort($items, function (array $a, array $b): int {
            return strcmp((string) $b['occurred_at'], (string) $a['occurred_at']);
        });

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentEvent(Event $e): array
    {
        return [
            'id' => $e->id,
            'type' => $e->type?->value ?? (string) $e->type,
            'type_label' => $e->type?->label() ?? (string) $e->type,
            'title' => (string) $e->title,
            'starts_at' => optional($e->starts_at)->toIso8601String(),
            'ends_at' => optional($e->ends_at)->toIso8601String(),
            'status' => $e->status?->value ?? (string) $e->status,
            'status_label' => $e->status?->label() ?? (string) $e->status,
            'location' => $e->location,
            'meeting_url' => $e->meeting_url,
            'responsible' => $e->responsible ? [
                'id' => $e->responsible->id,
                'name' => $e->responsible->name,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentTask(Task $t): array
    {
        return [
            'id' => $t->id,
            'title' => (string) $t->title,
            'priority' => $t->priority?->value,
            'priority_label' => $t->priority?->label(),
            'status' => $t->status?->value,
            'status_label' => $t->status?->label(),
            'due_at' => optional($t->due_at)->toIso8601String(),
            'completed_at' => optional($t->completed_at)->toIso8601String(),
            'assignee' => $t->assignee ? [
                'id' => $t->assignee->id,
                'name' => $t->assignee->name,
            ] : null,
        ];
    }

    /**
     * Últimas 50 entradas de auditoría asociadas al expediente. Devuelve
     * datos planos pensados para mostrar en pestaña "Historial".
     *
     * @return array<int, array<string, mixed>>
     */
    private function loadAuditLog(LegalCase $case): array
    {
        $logs = AuditLog::query()
            ->where('entity_type', LegalCase::class)
            ->where('entity_id', (string) $case->id)
            ->with('user:id,name')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return $logs->map(fn (AuditLog $l) => [
            'id' => (int) $l->id,
            'action' => (string) $l->action,
            'created_at' => optional($l->created_at)->toIso8601String(),
            'ip_address' => $l->ip_address,
            'user' => $l->user ? [
                'id' => $l->user->id,
                'name' => $l->user->name,
            ] : null,
        ])->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function presentProvision(Provision $p): array
    {
        return [
            'id' => $p->id,
            'requested_amount' => (string) $p->requested_amount,
            'received_amount' => (string) $p->received_amount,
            'requested_at' => optional($p->requested_at)->toDateString(),
            'received_at' => optional($p->received_at)->toDateString(),
            'concept' => $p->concept,
            'status' => $p->status instanceof ProvisionStatus ? $p->status->value : $p->status,
            'payment_method' => $p->payment_method instanceof PaymentMethod ? $p->payment_method->value : $p->payment_method,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentPayment(Payment $p): array
    {
        return [
            'id' => $p->id,
            'amount' => (string) $p->amount,
            'paid_at' => optional($p->paid_at)->toDateString(),
            'concept' => $p->concept,
            'payment_method' => $p->payment_method instanceof PaymentMethod ? $p->payment_method->value : $p->payment_method,
            'invoice_id' => $p->invoice_id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentExpense(Expense $e): array
    {
        return [
            'id' => $e->id,
            'amount' => (string) $e->amount,
            'expense_date' => optional($e->expense_date)->toDateString(),
            'concept' => $e->concept,
            'expense_type' => $e->expense_type instanceof ExpenseType ? $e->expense_type->value : $e->expense_type,
            'paid_to' => $e->paid_to,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentInvoice(Invoice $i): array
    {
        return [
            'id' => $i->id,
            'invoice_number' => $i->invoice_number,
            'status' => $i->status instanceof InvoiceStatus ? $i->status->value : $i->status,
            'issued_at' => optional($i->issued_at)->toDateString(),
            'total_amount' => (string) $i->total_amount,
            'base_amount' => (string) $i->base_amount,
            'vat_amount' => (string) $i->vat_amount,
            'withholding_amount' => (string) $i->withholding_amount,
        ];
    }

    /**
     * Resumen de una comunicación para el timeline del expediente.
     * El backend ya filtró las que el usuario no puede ver, así que aquí solo
     * formateamos.
     *
     * @return array<string, mixed>
     */
    private function presentCommunication(Communication $c, User $user): array
    {
        return [
            'id' => $c->id,
            'type' => $c->type instanceof CommunicationType ? $c->type->value : (string) $c->type,
            'type_label' => $c->type instanceof CommunicationType ? $c->type->label() : (string) $c->type,
            'direction' => $c->direction instanceof CommunicationDirection ? $c->direction->value : (string) $c->direction,
            'visibility' => $c->visibility instanceof CommunicationVisibility ? $c->visibility->value : (string) $c->visibility,
            'occurred_at' => optional($c->occurred_at)->toIso8601String(),
            'subject' => $c->subject,
            'summary' => $c->summary,
            'body_html' => $c->body_html,
            'next_action' => $c->next_action,
            'user' => $c->user ? [
                'id' => $c->user->id,
                'name' => $c->user->name,
            ] : null,
            'contact' => $c->contact ? [
                'id' => $c->contact->id,
                'name' => $c->contact->name,
            ] : null,
            'attachments' => $c->attachments->map(fn (Document $d) => [
                'id' => $d->id,
                'title' => $d->title,
                'mime_type' => $d->mime_type,
                'can_download' => $user->can('download', $d),
            ])->all(),
            'can_edit' => $user->can('update', $c),
            'can_delete' => $user->can('delete', $c),
        ];
    }

    /**
     * Resumen mínimo de un documento para la pestaña del expediente.
     * El detalle completo se sirve en `/documentos/{document}`.
     *
     * @return array<string, mixed>
     */
    private function presentDocumentSummary(Document $document, ?User $user): array
    {
        return [
            'id' => $document->id,
            'title' => $document->title,
            'document_type' => $document->document_type instanceof DocumentTypeEnum ? $document->document_type->value : $document->document_type,
            'document_date' => optional($document->document_date)->toDateString(),
            'mime_type' => $document->mime_type,
            'size_bytes' => (int) $document->size_bytes,
            'ocr_status' => $document->ocr_status instanceof OcrStatus ? $document->ocr_status->value : $document->ocr_status,
            'confidentiality_level' => $document->confidentiality_level instanceof ConfidentialityLevel ? $document->confidentiality_level->value : $document->confidentiality_level,
            'current_version' => (int) $document->current_version,
            'uploader' => $document->uploader ? [
                'id' => $document->uploader->id,
                'name' => $document->uploader->name,
            ] : null,
            'created_at' => optional($document->created_at)->toIso8601String(),
            'can_download' => $user !== null && $user->can('download', $document),
            'can_delete' => $user !== null && $user->can('delete', $document),
            'can_upload_version' => $user !== null && $user->can('update', $document),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(LegalCase $case): array
    {
        return [
            'id' => $case->id,
            'number' => $case->number,
            'legacy_number' => $case->legacy_number,
            'title' => $case->title,
            'subject' => $case->subject,
            'description' => $case->description,
            'legal_area' => $case->legal_area instanceof LegalArea ? $case->legal_area->value : $case->legal_area,
            'status' => $case->status instanceof CaseStatus ? $case->status->value : $case->status,
            'priority' => $case->priority instanceof CasePriority ? $case->priority->value : $case->priority,
            'confidentiality_level' => $case->confidentiality_level instanceof ConfidentialityLevel
                ? $case->confidentiality_level->value
                : $case->confidentiality_level,
            'opened_at' => optional($case->opened_at)->toDateString(),
            'closed_at' => optional($case->closed_at)->toDateString(),
            'archived_at' => optional($case->archived_at)->toIso8601String(),
            'client' => $case->client ? [
                'id' => $case->client->id,
                'display_name' => $case->client->display_name ?? null,
            ] : null,
            'responsible' => $case->responsible ? [
                'id' => $case->responsible->id,
                'name' => $case->responsible->name,
                'email' => $case->responsible->email,
            ] : null,
            'notes' => $case->notes,
        ];
    }
}
