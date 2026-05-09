<?php

namespace App\Http\Controllers\Reports;

use App\Enums\CaseStatus;
use App\Enums\EventType;
use App\Enums\InvoiceStatus;
use App\Enums\LegalArea;
use App\Enums\ProvisionStatus;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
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
 * Dashboard ejecutivo del despacho (Fase 8 / CLAUDE.md sec. 8).
 *
 * Reglas de visibilidad:
 *  - admin/dirección ven el reporte completo (`canViewAll = true`).
 *  - abogado ve solo sus casos.
 *  - colaborador_externo y solo_lectura sin `cases.viewAny` reciben 403.
 *  - Los importes solo se exponen a roles con `finance.view`.
 *  - Casos `muy_confidencial+` se excluyen para quien no tenga
 *    `cases.viewSensitive`.
 */
class IndexController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_if($user === null, 401);

        if (! $user->can('cases.viewAny') && ! $user->hasAnyRole([
            UserRole::Admin->value,
            UserRole::Direccion->value,
        ])) {
            abort(403);
        }

        $canViewAll = $user->hasAnyRole([
            UserRole::Admin->value,
            UserRole::Direccion->value,
        ]);
        $canViewFinance = $user->can('finance.view');
        $canViewSensitive = $user->can('cases.viewSensitive');

        // Rango por defecto: año en curso.
        $from = CarbonImmutable::instance(
            $request->date('from') ?? now()->startOfYear(),
        );
        $to = CarbonImmutable::instance(
            $request->date('to') ?? now()->endOfDay(),
        );
        $legalAreaFilter = (string) $request->string('legal_area');
        $responsibleFilter = $request->integer('responsible') ?: null;

        $caseScope = $this->scopedCaseQuery(
            $user,
            $canViewAll,
            $canViewSensitive,
            $legalAreaFilter,
            $responsibleFilter,
        );

        $reports = [
            'kpis' => $this->kpis(
                $user,
                $canViewAll,
                $canViewSensitive,
                $canViewFinance,
                $from,
                $to,
            ),
            'cases_by_status' => $this->countByStatus($caseScope),
            'cases_by_legal_area' => $this->countByLegalArea($caseScope),
            'cases_by_responsible' => $this->countByResponsible($caseScope),
            'monthly_cases' => $this->monthlyCases(
                $user,
                $canViewAll,
                $canViewSensitive,
                $legalAreaFilter,
                $responsibleFilter,
            ),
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
            'payments_in_range' => $canViewFinance
                ? $this->paymentsInRange($user, $canViewAll, $canViewSensitive, $from, $to)
                : null,
        ];

        return Inertia::render('reports/index', [
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'legal_area' => $legalAreaFilter,
                'responsible' => $responsibleFilter,
            ],
            'options' => [
                'legal_areas' => array_map(
                    fn (LegalArea $a) => ['value' => $a->value, 'label' => $a->label()],
                    LegalArea::cases()
                ),
                'statuses' => array_map(
                    fn (CaseStatus $s) => ['value' => $s->value, 'label' => $s->label()],
                    CaseStatus::cases()
                ),
            ],
            'canViewAll' => $canViewAll,
            'canViewFinance' => $canViewFinance,
            'reports' => $reports,
        ]);
    }

    /**
     * @return Builder<LegalCase>
     */
    private function scopedCaseQuery(
        User $user,
        bool $canViewAll,
        bool $canViewSensitive,
        string $legalArea,
        ?int $responsible,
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
        if ($responsible !== null) {
            $query->where('responsible_user_id', $responsible);
        }

        return $query;
    }

    /**
     * KPIs principales — cards de cabecera.
     *
     * @return array<string, mixed>
     */
    private function kpis(
        User $user,
        bool $canViewAll,
        bool $canViewSensitive,
        bool $canViewFinance,
        CarbonInterface $from,
        CarbonInterface $to,
    ): array {
        // Expedientes activos (no cerrados, no archivados).
        $activeCases = (clone $this->scopedCaseQuery($user, $canViewAll, $canViewSensitive, '', null))
            ->whereNotIn('status', [CaseStatus::Cerrado->value, CaseStatus::Archivado->value])
            ->count();

        // Expedientes abiertos en el rango.
        $openedInRange = (clone $this->scopedCaseQuery($user, $canViewAll, $canViewSensitive, '', null))
            ->whereBetween('opened_at', [$from->toDateString(), $to->toDateString()])
            ->count();

        // Expedientes cerrados en el rango.
        $closedInRange = (clone $this->scopedCaseQuery($user, $canViewAll, $canViewSensitive, '', null))
            ->whereBetween('closed_at', [$from->toDateString(), $to->toDateString()])
            ->count();

        // Próximas vistas (30 días).
        $upcomingTrialsQuery = Event::query()
            ->where('type', EventType::Juicio->value)
            ->where('starts_at', '>=', now())
            ->where('starts_at', '<=', now()->addDays(30));
        $this->applyEventCaseScope($upcomingTrialsQuery, $user, $canViewAll, $canViewSensitive);
        $upcomingTrials = (int) $upcomingTrialsQuery->count();

        // Tareas vencidas (due_at < hoy, status pendiente/en curso).
        $overdueTasksQuery = Task::query()
            ->whereIn('status', [TaskStatus::Pendiente->value, TaskStatus::EnCurso->value])
            ->whereNotNull('due_at')
            ->where('due_at', '<', now()->startOfDay());
        $this->applyTaskScope($overdueTasksQuery, $user, $canViewAll, $canViewSensitive);
        $overdueTasks = (int) $overdueTasksQuery->count();

        // Plazos críticos (próximos 7 días, no vencidos).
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
            // Cartera pendiente de cobro (facturas emitidas - cobrado).
            $invoicedQuery = Invoice::query()
                ->where('status', InvoiceStatus::Emitida->value);
            $this->applyInvoiceScope($invoicedQuery, $user, $canViewAll, $canViewSensitive);
            $invoicedTotal = (string) ($invoicedQuery->sum('total_amount') ?: '0');

            // Pagos en el rango.
            $paymentsRange = $this->paymentsInRange(
                $user,
                $canViewAll,
                $canViewSensitive,
                $from,
                $to,
            );

            // Provisiones pendientes total (solicitada - recibida).
            $provisionsPendingQuery = Provision::query()
                ->whereIn('status', [
                    ProvisionStatus::Solicitada->value,
                    ProvisionStatus::ParcialmenteRecibida->value,
                ]);
            $this->applyProvisionScope($provisionsPendingQuery, $user, $canViewAll, $canViewSensitive);
            $provisionsRequested = (string) ($provisionsPendingQuery->sum('requested_amount') ?: '0');
            $provisionsReceived = (string) ((clone $provisionsPendingQuery)->sum('received_amount') ?: '0');
            $provisionsPending = bcsub($provisionsRequested, $provisionsReceived, 2);

            $kpis = array_merge($kpis, [
                'invoiced_open_total' => $invoicedTotal,
                'collected_in_range' => $paymentsRange['total_amount'],
                'collected_count_in_range' => $paymentsRange['count'],
                'provisions_pending_total' => $provisionsPending,
            ]);
        }

        return $kpis;
    }

    /**
     * Series mensuales últimos 12 meses: aperturas y cierres.
     *
     * @return array<int, array<string, mixed>>
     */
    private function monthlyCases(
        User $user,
        bool $canViewAll,
        bool $canViewSensitive,
        string $legalArea,
        ?int $responsible,
    ): array {
        $start = now()->startOfMonth()->subMonths(11);
        $end = now()->endOfDay();

        $base = $this->scopedCaseQuery($user, $canViewAll, $canViewSensitive, $legalArea, $responsible);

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

    /**
     * Series mensuales últimos 12 meses: facturado vs cobrado.
     *
     * @return array<int, array<string, mixed>>
     */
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

    /**
     * Top 10 clientes por facturación emitida en el rango.
     *
     * @return array<int, array<string, mixed>>
     */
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

    /**
     * Tareas vencidas (overdue): due_at < hoy, status pendiente/en curso.
     *
     * @return array<int, array<string, mixed>>
     */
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
            'days_overdue' => optional($t->due_at)?->diffInDays(now(), false) !== null
                ? (int) abs(optional($t->due_at)->diffInDays(now()))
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
     * Expedientes sin movimiento (>60 días desde updated_at), abiertos.
     *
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

    /**
     * @return array<int, array<string, mixed>>
     */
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

        $this->applyEventCaseScope($query, $user, $canViewAll, $canViewSensitive);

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

    /**
     * @return array<int, array<string, mixed>>
     */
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

    /**
     * @return array<int, array<string, mixed>>
     */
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

    /**
     * @return array<string, mixed>
     */
    private function paymentsInRange(
        User $user,
        bool $canViewAll,
        bool $canViewSensitive,
        CarbonInterface $from,
        CarbonInterface $to,
    ): array {
        $query = Payment::query()
            ->whereBetween('paid_at', [$from->toDateString(), $to->toDateString()]);
        $this->applyPaymentScope($query, $user, $canViewAll, $canViewSensitive);

        $total = (string) ($query->sum('amount') ?: '0');
        $count = (int) (clone $query)->count();

        return [
            'count' => $count,
            'total_amount' => $total,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ];
    }

    /**
     * @param  Builder<Event>  $query
     */
    private function applyEventCaseScope(
        Builder $query,
        User $user,
        bool $canViewAll,
        bool $canViewSensitive,
    ): void {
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

    /**
     * @param  Builder<Task>  $query
     */
    private function applyTaskScope(
        Builder $query,
        User $user,
        bool $canViewAll,
        bool $canViewSensitive,
    ): void {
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

    /**
     * @param  Builder<Invoice>  $query
     */
    private function applyInvoiceScope(
        Builder $query,
        User $user,
        bool $canViewAll,
        bool $canViewSensitive,
    ): void {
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

    /**
     * @param  Builder<Payment>  $query
     */
    private function applyPaymentScope(
        Builder $query,
        User $user,
        bool $canViewAll,
        bool $canViewSensitive,
    ): void {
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

    /**
     * @param  Builder<Provision>  $query
     */
    private function applyProvisionScope(
        Builder $query,
        User $user,
        bool $canViewAll,
        bool $canViewSensitive,
    ): void {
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
