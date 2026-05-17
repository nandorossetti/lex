<?php

namespace App\Http\Controllers;

use App\Enums\CaseStatus;
use App\Enums\EventType;
use App\Enums\InvoiceStatus;
use App\Enums\LegalArea;
use App\Enums\ProvisionStatus;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Communication;
use App\Models\Document;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\LegalCase;
use App\Models\Payment;
use App\Models\Provision;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Panel del despacho (CLAUDE.md sec. 8).
 *
 * Fusión de Dashboard + Informes en un único panel ejecutivo:
 *
 *   - Lead editorial: cifras críticas en una frase humana.
 *   - Filtros: rango de fechas y materia.
 *   - KPIs operativos + financieros (si `finance.view`).
 *   - Charts: aperturas/cierres mensuales, facturado vs cobrado, donuts
 *     por estado y por materia, bar horizontal de carga por responsable.
 *   - Listas: próximas vistas, tareas vencidas, plazos críticos,
 *     provisiones pendientes, top clientes, expedientes sin movimiento,
 *     documentos / comunicaciones recientes.
 *
 * Todo respeta scope (responsable / sensibles) por permisos.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_if($user === null, 401);

        $canViewFinance = $user->can('finance.view');
        $canViewAll = $user->hasAnyRole([
            UserRole::Admin->value,
            UserRole::Direccion->value,
        ]);
        $canViewSensitive = $user->can('cases.viewSensitive');

        $from = CarbonImmutable::instance(
            $request->date('from') ?? now()->startOfYear(),
        );
        $to = CarbonImmutable::instance(
            $request->date('to') ?? now()->endOfDay(),
        );
        $legalAreaFilter = (string) $request->string('legal_area');

        $caseScope = $this->scopedCaseQuery(
            $user,
            $canViewAll,
            $canViewSensitive,
            $legalAreaFilter,
        );

        return Inertia::render('dashboard', [
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'legal_area' => $legalAreaFilter,
            ],
            'options' => [
                'legal_areas' => array_map(
                    fn (LegalArea $a) => ['value' => $a->value, 'label' => $a->label()],
                    LegalArea::cases(),
                ),
            ],
            'kpis' => $this->kpis($user, $canViewAll, $canViewSensitive, $canViewFinance, $from, $to),
            'cases_by_status' => $this->countByStatus($caseScope),
            'cases_by_legal_area' => $this->countByLegalArea($caseScope),
            'cases_by_responsible' => $this->countByResponsible($caseScope),
            'monthly_cases' => $this->monthlyCases($user, $canViewAll, $canViewSensitive, $legalAreaFilter),
            'monthly_finance' => $canViewFinance
                ? $this->monthlyFinance($user, $canViewAll, $canViewSensitive)
                : null,
            'top_clients' => $canViewFinance
                ? $this->topClients($user, $canViewAll, $canViewSensitive, $from, $to)
                : null,
            'upcoming_trials' => $this->upcomingTrials($user, $canViewAll, $canViewSensitive),
            'critical_deadlines' => $this->criticalDeadlines($user, $canViewAll, $canViewSensitive),
            'overdue_tasks' => $this->overdueTasks($user, $canViewAll, $canViewSensitive),
            'stale_cases' => $this->staleCases($caseScope),
            'pending_provisions' => $canViewFinance
                ? $this->pendingProvisions($user, $canViewAll, $canViewSensitive)
                : null,
            'recent_documents' => $this->recentDocuments($user, $canViewSensitive),
            'recent_communications' => $this->recentCommunications($user, $canViewAll, $canViewSensitive),
            'permissions' => [
                'canViewFinance' => $canViewFinance,
                'canViewAll' => $canViewAll,
            ],
        ]);
    }

    /** @return Builder<LegalCase> */
    private function scopedCaseQuery(
        User $user,
        bool $canViewAll,
        bool $canViewSensitive,
        string $legalArea,
    ): Builder {
        $query = LegalCase::query()->whereNull('archived_at');

        if (! $canViewAll && $user->hasAnyRole([
            UserRole::Abogado->value,
            UserRole::ColaboradorExterno->value,
        ])) {
            $query->where('responsible_user_id', $user->getKey());
        }

        if (! $canViewSensitive) {
            $query->whereNotIn('confidentiality_level', [
                'muy_confidencial', 'especialmente_protegido',
            ]);
        }

        if ($legalArea !== '') {
            $query->where('legal_area', $legalArea);
        }

        return $query;
    }

    /** @return array<string, mixed> */
    private function kpis(
        User $user,
        bool $canViewAll,
        bool $canViewSensitive,
        bool $canViewFinance,
        CarbonInterface $from,
        CarbonInterface $to,
    ): array {
        $activeCases = (clone $this->scopedCaseQuery($user, $canViewAll, $canViewSensitive, ''))
            ->whereNotIn('status', [CaseStatus::Cerrado->value, CaseStatus::Archivado->value])
            ->count();

        $openedInRange = (clone $this->scopedCaseQuery($user, $canViewAll, $canViewSensitive, ''))
            ->whereBetween('opened_at', [$from->toDateString(), $to->toDateString()])
            ->count();

        $closedInRange = (clone $this->scopedCaseQuery($user, $canViewAll, $canViewSensitive, ''))
            ->whereBetween('closed_at', [$from->toDateString(), $to->toDateString()])
            ->count();

        $upcomingTrialsQuery = Event::query()
            ->where('type', EventType::Juicio->value)
            ->where('starts_at', '>=', now())
            ->where('starts_at', '<=', now()->addDays(30));
        $this->applyEventScope($upcomingTrialsQuery, $user, $canViewAll, $canViewSensitive);
        $upcomingTrials = (int) $upcomingTrialsQuery->count();

        $overdueQuery = Task::query()
            ->whereIn('status', [TaskStatus::Pendiente->value, TaskStatus::EnCurso->value])
            ->whereNotNull('due_at')
            ->where('due_at', '<', now()->startOfDay());
        $this->applyTaskScope($overdueQuery, $user, $canViewAll, $canViewSensitive);
        $overdueTasks = (int) $overdueQuery->count();

        $criticalQuery = Task::query()
            ->whereIn('status', [TaskStatus::Pendiente->value, TaskStatus::EnCurso->value])
            ->whereNotNull('due_at')
            ->whereBetween('due_at', [now()->startOfDay(), now()->addDays(7)->endOfDay()]);
        $this->applyTaskScope($criticalQuery, $user, $canViewAll, $canViewSensitive);
        $criticalDeadlines = (int) $criticalQuery->count();

        $kpis = [
            'active_cases' => $activeCases,
            'opened_in_range' => $openedInRange,
            'closed_in_range' => $closedInRange,
            'upcoming_trials' => $upcomingTrials,
            'overdue_tasks' => $overdueTasks,
            'critical_deadlines_7d' => $criticalDeadlines,
        ];

        if ($canViewFinance) {
            $invoicedQuery = Invoice::query()->where('status', InvoiceStatus::Emitida->value);
            $this->applyInvoiceScope($invoicedQuery, $user, $canViewAll, $canViewSensitive);
            $invoicedTotal = (string) ($invoicedQuery->sum('total_amount') ?: '0');

            $paymentsQuery = Payment::query()
                ->whereBetween('paid_at', [$from->toDateString(), $to->toDateString()]);
            $this->applyPaymentScope($paymentsQuery, $user, $canViewAll, $canViewSensitive);
            $collectedTotal = (string) ($paymentsQuery->sum('amount') ?: '0');
            $collectedCount = (int) (clone $paymentsQuery)->count();

            $provisionsQuery = Provision::query()
                ->whereIn('status', [
                    ProvisionStatus::Solicitada->value,
                    ProvisionStatus::ParcialmenteRecibida->value,
                ]);
            $this->applyProvisionScope($provisionsQuery, $user, $canViewAll, $canViewSensitive);
            $provisionsRequested = (string) ($provisionsQuery->sum('requested_amount') ?: '0');
            $provisionsReceived = (string) ((clone $provisionsQuery)->sum('received_amount') ?: '0');
            $provisionsPending = bcsub($provisionsRequested, $provisionsReceived, 2);

            $kpis = array_merge($kpis, [
                'invoiced_open_total' => $invoicedTotal,
                'collected_in_range' => $collectedTotal,
                'collected_count_in_range' => $collectedCount,
                'provisions_pending_total' => $provisionsPending,
            ]);
        }

        return $kpis;
    }

    /** @return array<int, array<string, mixed>> */
    private function monthlyCases(
        User $user,
        bool $canViewAll,
        bool $canViewSensitive,
        string $legalArea,
    ): array {
        $start = now()->startOfMonth()->subMonths(11);
        $end = now()->endOfDay();

        $base = $this->scopedCaseQuery($user, $canViewAll, $canViewSensitive, $legalArea);

        $opened = (clone $base)
            ->getQuery()
            ->whereBetween('opened_at', [$start->toDateString(), $end->toDateString()])
            ->select(DB::raw("to_char(opened_at, 'YYYY-MM') as bucket"), DB::raw('count(*) as total'))
            ->groupBy('bucket')
            ->pluck('total', 'bucket');

        $closed = (clone $base)
            ->getQuery()
            ->whereNotNull('closed_at')
            ->whereBetween('closed_at', [$start->toDateString(), $end->toDateString()])
            ->select(DB::raw("to_char(closed_at, 'YYYY-MM') as bucket"), DB::raw('count(*) as total'))
            ->groupBy('bucket')
            ->pluck('total', 'bucket');

        $rows = [];
        $cursor = $start->copy();
        for ($i = 0; $i < 12; $i++) {
            $key = $cursor->format('Y-m');
            $rows[] = [
                'month' => $key,
                'label' => $cursor->isoFormat('MMM'),
                'opened' => (int) ($opened[$key] ?? 0),
                'closed' => (int) ($closed[$key] ?? 0),
            ];
            $cursor->addMonth();
        }

        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    private function monthlyFinance(
        User $user,
        bool $canViewAll,
        bool $canViewSensitive,
    ): array {
        $start = now()->startOfMonth()->subMonths(11);
        $end = now()->endOfDay();

        $invoicedQuery = Invoice::query()
            ->where('status', InvoiceStatus::Emitida->value)
            ->whereNotNull('issued_at')
            ->whereBetween('issued_at', [$start->toDateString(), $end->toDateString()]);
        $this->applyInvoiceScope($invoicedQuery, $user, $canViewAll, $canViewSensitive);

        $invoiced = $invoicedQuery
            ->getQuery()
            ->select(
                DB::raw("to_char(issued_at, 'YYYY-MM') as bucket"),
                DB::raw('coalesce(sum(total_amount), 0) as total'),
            )
            ->groupBy('bucket')
            ->pluck('total', 'bucket');

        $collectedQuery = Payment::query()
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$start->toDateString(), $end->toDateString()]);
        $this->applyPaymentScope($collectedQuery, $user, $canViewAll, $canViewSensitive);

        $collected = $collectedQuery
            ->getQuery()
            ->select(
                DB::raw("to_char(paid_at, 'YYYY-MM') as bucket"),
                DB::raw('coalesce(sum(amount), 0) as total'),
            )
            ->groupBy('bucket')
            ->pluck('total', 'bucket');

        $rows = [];
        $cursor = $start->copy();
        for ($i = 0; $i < 12; $i++) {
            $key = $cursor->format('Y-m');
            $rows[] = [
                'month' => $key,
                'label' => $cursor->isoFormat('MMM'),
                'invoiced' => (string) ($invoiced[$key] ?? '0'),
                'collected' => (string) ($collected[$key] ?? '0'),
            ];
            $cursor->addMonth();
        }

        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    private function topClients(
        User $user,
        bool $canViewAll,
        bool $canViewSensitive,
        CarbonInterface $from,
        CarbonInterface $to,
    ): array {
        $query = Invoice::query()
            ->where('status', InvoiceStatus::Emitida->value)
            ->whereBetween('issued_at', [$from->toDateString(), $to->toDateString()]);
        $this->applyInvoiceScope($query, $user, $canViewAll, $canViewSensitive);

        $rows = $query
            ->getQuery()
            ->select('client_id', DB::raw('coalesce(sum(total_amount), 0) as total'), DB::raw('count(*) as invoices_count'))
            ->whereNotNull('client_id')
            ->groupBy('client_id')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        $clientIds = $rows->pluck('client_id')->all();
        $clients = DB::table('clients')
            ->whereIn('id', $clientIds)
            ->select('id', DB::raw("coalesce(business_name, trim(coalesce(name, '') || ' ' || coalesce(surname, ''))) as display_name"))
            ->pluck('display_name', 'id');

        return $rows->map(fn ($row) => [
            'client_id' => (int) $row->client_id,
            'name' => $clients[(int) $row->client_id] ?? '—',
            'total' => (string) $row->total,
            'invoices_count' => (int) $row->invoices_count,
        ])->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function overdueTasks(
        User $user,
        bool $canViewAll,
        bool $canViewSensitive,
    ): array {
        $query = Task::query()
            ->whereIn('status', [TaskStatus::Pendiente->value, TaskStatus::EnCurso->value])
            ->whereNotNull('due_at')
            ->where('due_at', '<', now()->startOfDay())
            ->orderBy('due_at')
            ->with(['case:id,number,title,confidentiality_level,responsible_user_id', 'assignee:id,name']);
        $this->applyTaskScope($query, $user, $canViewAll, $canViewSensitive);

        return $query->limit(25)->get()->map(fn (Task $t) => [
            'id' => (int) $t->id,
            'title' => (string) $t->title,
            'due_at' => optional($t->due_at)->toIso8601String(),
            'days_overdue' => $t->due_at !== null
                ? (int) abs($t->due_at->diffInDays(now()))
                : 0,
            'assignee' => $t->assignee ? ['id' => $t->assignee->id, 'name' => $t->assignee->name] : null,
            'case' => $t->case ? [
                'id' => $t->case->id,
                'number' => $t->case->number,
                'title' => $t->case->title,
            ] : null,
        ])->all();
    }

    /**
     * @param  Builder<LegalCase>  $base
     * @return array<int, array<string, mixed>>
     */
    private function staleCases(Builder $base): array
    {
        $threshold = now()->subDays(60);

        return (clone $base)
            ->whereNotIn('status', [CaseStatus::Cerrado->value, CaseStatus::Archivado->value])
            ->where('updated_at', '<', $threshold)
            ->orderBy('updated_at')
            ->limit(15)
            ->get(['id', 'number', 'title', 'status', 'legal_area', 'responsible_user_id', 'updated_at'])
            ->map(fn (LegalCase $c) => [
                'id' => (int) $c->id,
                'number' => (string) $c->number,
                'title' => (string) $c->title,
                'status' => (string) ($c->status?->value ?? $c->status),
                'status_label' => CaseStatus::tryFrom((string) ($c->status?->value ?? $c->status))?->label()
                    ?? (string) ($c->status?->value ?? $c->status),
                'legal_area' => (string) ($c->legal_area?->value ?? $c->legal_area),
                'days_since_update' => (int) abs($c->updated_at?->diffInDays(now()) ?? 0),
            ])->all();
    }

    /**
     * @param  Builder<LegalCase>  $base
     * @return array<int, array<string, mixed>>
     */
    private function countByStatus(Builder $base): array
    {
        $rows = (clone $base)
            ->getQuery()
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->orderBy('status')
            ->get();

        return $rows->map(fn ($row) => [
            'status' => (string) $row->status,
            'label' => CaseStatus::tryFrom((string) $row->status)?->label() ?? (string) $row->status,
            'count' => (int) $row->total,
        ])->all();
    }

    /**
     * @param  Builder<LegalCase>  $base
     * @return array<int, array<string, mixed>>
     */
    private function countByLegalArea(Builder $base): array
    {
        $rows = (clone $base)
            ->getQuery()
            ->select('legal_area', DB::raw('count(*) as total'))
            ->groupBy('legal_area')
            ->orderBy('legal_area')
            ->get();

        return $rows->map(fn ($row) => [
            'legal_area' => (string) $row->legal_area,
            'label' => LegalArea::tryFrom((string) $row->legal_area)?->label() ?? (string) $row->legal_area,
            'count' => (int) $row->total,
        ])->all();
    }

    /**
     * @param  Builder<LegalCase>  $base
     * @return array<int, array<string, mixed>>
     */
    private function countByResponsible(Builder $base): array
    {
        $rows = (clone $base)
            ->getQuery()
            ->select('responsible_user_id', DB::raw('count(*) as total'))
            ->whereNotNull('responsible_user_id')
            ->groupBy('responsible_user_id')
            ->orderByDesc('total')
            ->limit(20)
            ->get();

        $userIds = $rows->pluck('responsible_user_id')->all();
        $users = User::query()
            ->whereIn('id', $userIds)
            ->pluck('name', 'id')
            ->all();

        return $rows->map(fn ($row) => [
            'responsible_user_id' => (int) $row->responsible_user_id,
            'name' => $users[(int) $row->responsible_user_id] ?? '—',
            'count' => (int) $row->total,
        ])->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function upcomingTrials(
        User $user,
        bool $canViewAll,
        bool $canViewSensitive,
    ): array {
        $query = Event::query()
            ->where('type', EventType::Juicio->value)
            ->where('starts_at', '>=', now())
            ->where('starts_at', '<=', now()->addDays(30))
            ->orderBy('starts_at')
            ->with(['case:id,number,title,confidentiality_level,responsible_user_id']);
        $this->applyEventScope($query, $user, $canViewAll, $canViewSensitive);

        return $query->limit(50)->get()->map(fn (Event $e) => [
            'id' => (int) $e->id,
            'title' => (string) $e->title,
            'starts_at' => optional($e->starts_at)->toIso8601String(),
            'case' => $e->case ? [
                'id' => $e->case->id,
                'number' => $e->case->number,
                'title' => $e->case->title,
            ] : null,
        ])->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function criticalDeadlines(
        User $user,
        bool $canViewAll,
        bool $canViewSensitive,
    ): array {
        $query = Task::query()
            ->whereIn('status', [TaskStatus::Pendiente->value, TaskStatus::EnCurso->value])
            ->whereNotNull('due_at')
            ->whereBetween('due_at', [now()->startOfDay(), now()->addDays(15)->endOfDay()])
            ->orderBy('due_at')
            ->with(['case:id,number,title,confidentiality_level,responsible_user_id', 'assignee:id,name']);
        $this->applyTaskScope($query, $user, $canViewAll, $canViewSensitive);

        return $query->limit(50)->get()->map(fn (Task $t) => [
            'id' => (int) $t->id,
            'title' => (string) $t->title,
            'due_at' => optional($t->due_at)->toIso8601String(),
            'assignee' => $t->assignee ? ['id' => $t->assignee->id, 'name' => $t->assignee->name] : null,
            'case' => $t->case ? [
                'id' => $t->case->id,
                'number' => $t->case->number,
                'title' => $t->case->title,
            ] : null,
        ])->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function pendingProvisions(
        User $user,
        bool $canViewAll,
        bool $canViewSensitive,
    ): array {
        $query = Provision::query()
            ->whereIn('status', [
                ProvisionStatus::Solicitada->value,
                ProvisionStatus::ParcialmenteRecibida->value,
            ])
            ->orderByDesc('requested_at')
            ->with(['case:id,number,title,confidentiality_level,responsible_user_id']);
        $this->applyProvisionScope($query, $user, $canViewAll, $canViewSensitive);

        return $query->limit(50)->get()->map(fn (Provision $p) => [
            'id' => (int) $p->id,
            'requested_amount' => (string) $p->requested_amount,
            'received_amount' => (string) $p->received_amount,
            'requested_at' => optional($p->requested_at)->toDateString(),
            'concept' => $p->concept,
            'status' => (string) ($p->status?->value ?? $p->status),
            'case' => $p->case ? [
                'id' => $p->case->id,
                'number' => $p->case->number,
            ] : null,
        ])->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function recentDocuments(User $user, bool $canViewSensitive): array
    {
        $query = Document::query()
            ->where('uploaded_by', $user->getKey())
            ->orderByDesc('id')
            ->with(['case:id,number,title,confidentiality_level,responsible_user_id']);

        if (! $canViewSensitive) {
            $query->whereNotIn('confidentiality_level', [
                'muy_confidencial', 'especialmente_protegido',
            ])->where(function (Builder $q) {
                $q->whereNull('case_id')
                    ->orWhereHas('case', fn (Builder $cq) => $cq->whereNotIn('confidentiality_level', [
                        'muy_confidencial', 'especialmente_protegido',
                    ]));
            });
        }

        return $query->limit(5)->get()->map(fn (Document $d) => [
            'id' => (int) $d->id,
            'title' => (string) $d->title,
            'document_type' => (string) ($d->document_type?->value ?? $d->document_type),
            'created_at' => optional($d->created_at)->toIso8601String(),
            'case' => $d->case ? [
                'id' => $d->case->id,
                'number' => $d->case->number,
            ] : null,
        ])->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function recentCommunications(User $user, bool $canViewAll, bool $canViewSensitive): array
    {
        $query = Communication::query()
            ->orderByDesc('occurred_at')
            ->with(['case:id,number,title,confidentiality_level,responsible_user_id']);

        if (! $canViewAll && $user->hasAnyRole([
            UserRole::Abogado->value, UserRole::ColaboradorExterno->value,
        ])) {
            $query->whereHas('case', fn (Builder $cq) => $cq->where('responsible_user_id', $user->getKey()));
        }
        if (! $canViewSensitive) {
            $query->whereHas('case', fn (Builder $cq) => $cq->whereNotIn('confidentiality_level', [
                'muy_confidencial', 'especialmente_protegido',
            ]));
        }

        return $query->limit(5)->get()
            ->filter(fn (Communication $c) => $user->can('view', $c))
            ->values()
            ->map(fn (Communication $c) => [
                'id' => (int) $c->id,
                'subject' => $c->subject,
                'type' => (string) ($c->type?->value ?? $c->type),
                'occurred_at' => optional($c->occurred_at)->toIso8601String(),
                'case' => $c->case ? [
                    'id' => $c->case->id,
                    'number' => $c->case->number,
                ] : null,
            ])->all();
    }

    /** @param  Builder<Event>  $query */
    private function applyEventScope(Builder $query, User $user, bool $canViewAll, bool $canViewSensitive): void
    {
        if (! $canViewAll && $user->hasAnyRole([
            UserRole::Abogado->value, UserRole::ColaboradorExterno->value,
        ])) {
            $query->whereHas('case', fn (Builder $cq) => $cq->where('responsible_user_id', $user->getKey()));
        }
        if (! $canViewSensitive) {
            $query->where(function (Builder $q) {
                $q->whereNull('case_id')
                    ->orWhereHas('case', fn (Builder $cq) => $cq->whereNotIn('confidentiality_level', [
                        'muy_confidencial', 'especialmente_protegido',
                    ]));
            });
        }
    }

    /** @param  Builder<Task>  $query */
    private function applyTaskScope(Builder $query, User $user, bool $canViewAll, bool $canViewSensitive): void
    {
        if (! $canViewAll && $user->hasAnyRole([
            UserRole::Abogado->value, UserRole::ColaboradorExterno->value,
        ])) {
            $query->where(function (Builder $q) use ($user) {
                $q->where('assigned_to', $user->getKey())
                    ->orWhereHas('case', fn (Builder $cq) => $cq->where('responsible_user_id', $user->getKey()));
            });
        }
        if (! $canViewSensitive) {
            $query->where(function (Builder $q) {
                $q->whereNull('case_id')
                    ->orWhereHas('case', fn (Builder $cq) => $cq->whereNotIn('confidentiality_level', [
                        'muy_confidencial', 'especialmente_protegido',
                    ]));
            });
        }
    }

    /** @param  Builder<Invoice>  $query */
    private function applyInvoiceScope(Builder $query, User $user, bool $canViewAll, bool $canViewSensitive): void
    {
        if (! $canViewAll && $user->hasAnyRole([
            UserRole::Abogado->value, UserRole::ColaboradorExterno->value,
        ])) {
            $query->whereHas('case', fn (Builder $cq) => $cq->where('responsible_user_id', $user->getKey()));
        }
        if (! $canViewSensitive) {
            $query->whereHas('case', fn (Builder $cq) => $cq->whereNotIn('confidentiality_level', [
                'muy_confidencial', 'especialmente_protegido',
            ]));
        }
    }

    /** @param  Builder<Payment>  $query */
    private function applyPaymentScope(Builder $query, User $user, bool $canViewAll, bool $canViewSensitive): void
    {
        if (! $canViewAll && $user->hasAnyRole([
            UserRole::Abogado->value, UserRole::ColaboradorExterno->value,
        ])) {
            $query->whereHas('case', fn (Builder $cq) => $cq->where('responsible_user_id', $user->getKey()));
        }
        if (! $canViewSensitive) {
            $query->whereHas('case', fn (Builder $cq) => $cq->whereNotIn('confidentiality_level', [
                'muy_confidencial', 'especialmente_protegido',
            ]));
        }
    }

    /** @param  Builder<Provision>  $query */
    private function applyProvisionScope(Builder $query, User $user, bool $canViewAll, bool $canViewSensitive): void
    {
        if (! $canViewAll && $user->hasAnyRole([
            UserRole::Abogado->value, UserRole::ColaboradorExterno->value,
        ])) {
            $query->whereHas('case', fn (Builder $cq) => $cq->where('responsible_user_id', $user->getKey()));
        }
        if (! $canViewSensitive) {
            $query->whereHas('case', fn (Builder $cq) => $cq->whereNotIn('confidentiality_level', [
                'muy_confidencial', 'especialmente_protegido',
            ]));
        }
    }
}
