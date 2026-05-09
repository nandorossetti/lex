<?php

namespace App\Http\Controllers;

use App\Enums\CaseStatus;
use App\Enums\InvoiceStatus;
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dashboard real (Fase 8 / CLAUDE.md sec. 8). Muestra alertas accionables:
 * próximas vistas, plazos vencidos, tareas pendientes, provisiones pendientes,
 * documentos y comunicaciones recientes. Todo respeta scope/permisos.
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

        return Inertia::render('dashboard', [
            'cases_by_status' => $this->casesByStatus($user, $canViewAll, $canViewSensitive),
            'upcoming_events' => $this->upcomingEvents($user, $canViewAll, $canViewSensitive),
            'pending_tasks' => $this->pendingTasks($user, $canViewAll, $canViewSensitive),
            'pending_provisions' => $canViewFinance
                ? $this->pendingProvisions($user, $canViewAll, $canViewSensitive)
                : null,
            'recent_documents' => $this->recentDocuments($user, $canViewAll, $canViewSensitive),
            'recent_communications' => $this->recentCommunications($user, $canViewAll, $canViewSensitive),
            'cases_per_month' => $this->casesPerMonth($user, $canViewAll, $canViewSensitive),
            'invoiced_vs_collected' => $canViewFinance
                ? $this->invoicedVsCollected($user, $canViewAll, $canViewSensitive)
                : null,
            'permissions' => [
                'canViewFinance' => $canViewFinance,
                'canViewAll' => $canViewAll,
            ],
        ]);
    }

    /**
     * Serie temporal: número de expedientes abiertos por mes en los últimos 6
     * meses. Respeta scope (responsable / sensibles).
     *
     * @return array<int, array<string, mixed>>
     */
    private function casesPerMonth(User $user, bool $canViewAll, bool $canViewSensitive): array
    {
        $start = CarbonImmutable::now()->startOfMonth()->subMonths(5);
        $end = CarbonImmutable::now()->endOfMonth();

        $query = LegalCase::query()
            ->whereNotNull('opened_at')
            ->whereBetween('opened_at', [$start, $end]);
        $this->applyCaseScope($query, $user, $canViewAll, $canViewSensitive);

        $rows = $query->getQuery()
            ->select(DB::raw("to_char(opened_at, 'YYYY-MM') as period"), DB::raw('count(*) as total'))
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->keyBy('period');

        // Construimos los 6 meses aunque no tengan datos (para que el chart no
        // tenga huecos).
        $series = [];
        for ($i = 0; $i < 6; $i++) {
            $period = $start->addMonths($i);
            $key = $period->format('Y-m');
            $series[] = [
                'period' => $key,
                'label' => $this->monthLabel($period),
                'count' => (int) ($rows->get($key)->total ?? 0),
            ];
        }

        return $series;
    }

    /**
     * Serie temporal financiera: total facturado vs total cobrado por mes en
     * los últimos 6 meses.
     *
     * @return array<int, array<string, mixed>>
     */
    private function invoicedVsCollected(User $user, bool $canViewAll, bool $canViewSensitive): array
    {
        $start = CarbonImmutable::now()->startOfMonth()->subMonths(5);
        $end = CarbonImmutable::now()->endOfMonth();

        // Facturado: facturas no anuladas.
        $invoicesQuery = Invoice::query()
            ->whereNotNull('issued_at')
            ->whereBetween('issued_at', [$start, $end])
            ->whereNot('status', InvoiceStatus::Anulada->value);

        if (! $canViewAll && $user->hasAnyRole([
            UserRole::Abogado->value, UserRole::ColaboradorExterno->value,
        ])) {
            $invoicesQuery->whereHas('case', fn (Builder $cq) => $cq->where('responsible_user_id', $user->getKey()));
        }
        if (! $canViewSensitive) {
            $invoicesQuery->whereHas('case', fn (Builder $cq) => $cq->whereNotIn('confidentiality_level', [
                'muy_confidencial', 'especialmente_protegido',
            ]));
        }

        $invoicedRows = $invoicesQuery->getQuery()
            ->select(
                DB::raw("to_char(issued_at, 'YYYY-MM') as period"),
                DB::raw('coalesce(sum(total_amount), 0) as total'),
            )
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->keyBy('period');

        // Cobrado: pagos.
        $paymentsQuery = Payment::query()
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$start, $end]);

        if (! $canViewAll && $user->hasAnyRole([
            UserRole::Abogado->value, UserRole::ColaboradorExterno->value,
        ])) {
            $paymentsQuery->whereHas('case', fn (Builder $cq) => $cq->where('responsible_user_id', $user->getKey()));
        }
        if (! $canViewSensitive) {
            $paymentsQuery->whereHas('case', fn (Builder $cq) => $cq->whereNotIn('confidentiality_level', [
                'muy_confidencial', 'especialmente_protegido',
            ]));
        }

        $paymentRows = $paymentsQuery->getQuery()
            ->select(
                DB::raw("to_char(paid_at, 'YYYY-MM') as period"),
                DB::raw('coalesce(sum(amount), 0) as total'),
            )
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->keyBy('period');

        $series = [];
        for ($i = 0; $i < 6; $i++) {
            $period = $start->addMonths($i);
            $key = $period->format('Y-m');
            $series[] = [
                'period' => $key,
                'label' => $this->monthLabel($period),
                'invoiced' => (string) ($invoicedRows->get($key)->total ?? '0'),
                'collected' => (string) ($paymentRows->get($key)->total ?? '0'),
            ];
        }

        return $series;
    }

    private function monthLabel(CarbonImmutable $period): string
    {
        $months = [
            1 => 'ene', 'feb', 'mar', 'abr', 'may', 'jun',
            'jul', 'ago', 'sep', 'oct', 'nov', 'dic',
        ];

        return $months[(int) $period->format('n')];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function casesByStatus(User $user, bool $canViewAll, bool $canViewSensitive): array
    {
        $query = LegalCase::query()->whereNull('archived_at');
        $this->applyCaseScope($query, $user, $canViewAll, $canViewSensitive);

        // Bypass Eloquent casts (status es enum) usando query builder bruto.
        $rows = $query->getQuery()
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
     * @return array<int, array<string, mixed>>
     */
    private function upcomingEvents(User $user, bool $canViewAll, bool $canViewSensitive): array
    {
        $query = Event::query()
            ->where('starts_at', '>=', now())
            ->where('starts_at', '<=', now()->addDays(14))
            ->orderBy('starts_at')
            ->with(['case:id,number,title,confidentiality_level,responsible_user_id']);

        if (! $canViewAll && $user->hasAnyRole([
            UserRole::Abogado->value, UserRole::ColaboradorExterno->value,
        ])) {
            $query->where(function (Builder $q) use ($user) {
                $q->where('user_id', $user->getKey())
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

        return $query->limit(10)->get()->map(fn (Event $e) => [
            'id' => (int) $e->id,
            'type' => (string) ($e->type?->value ?? $e->type),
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
    private function pendingTasks(User $user, bool $canViewAll, bool $canViewSensitive): array
    {
        $query = Task::query()
            ->whereIn('status', [
                TaskStatus::Pendiente->value,
                TaskStatus::EnCurso->value,
                TaskStatus::Bloqueada->value,
            ])
            ->whereNull('completed_at')
            ->orderByRaw('due_at IS NULL ASC')
            ->orderBy('due_at')
            ->with(['case:id,number,title,confidentiality_level,responsible_user_id']);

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

        return $query->limit(15)->get()->map(fn (Task $t) => [
            'id' => (int) $t->id,
            'title' => (string) $t->title,
            'status' => (string) ($t->status?->value ?? $t->status),
            'priority' => (string) ($t->priority?->value ?? $t->priority),
            'due_at' => optional($t->due_at)->toIso8601String(),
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
    private function pendingProvisions(User $user, bool $canViewAll, bool $canViewSensitive): array
    {
        $query = Provision::query()
            ->whereIn('status', [
                ProvisionStatus::Solicitada->value,
                ProvisionStatus::ParcialmenteRecibida->value,
            ])
            ->orderByDesc('requested_at')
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

        return $query->limit(10)->get()->map(fn (Provision $p) => [
            'id' => (int) $p->id,
            'requested_amount' => (string) $p->requested_amount,
            'received_amount' => (string) $p->received_amount,
            'requested_at' => optional($p->requested_at)->toDateString(),
            'status' => (string) ($p->status?->value ?? $p->status),
            'case' => $p->case ? [
                'id' => $p->case->id,
                'number' => $p->case->number,
            ] : null,
        ])->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function recentDocuments(User $user, bool $canViewAll, bool $canViewSensitive): array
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

    /**
     * @return array<int, array<string, mixed>>
     */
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

    /**
     * @param  Builder<LegalCase>  $query
     */
    private function applyCaseScope(
        Builder $query,
        User $user,
        bool $canViewAll,
        bool $canViewSensitive,
    ): void {
        if (! $canViewAll && $user->hasAnyRole([
            UserRole::Abogado->value, UserRole::ColaboradorExterno->value,
        ])) {
            $query->where('responsible_user_id', $user->getKey());
        }
        if (! $canViewSensitive) {
            $query->whereNotIn('confidentiality_level', [
                'muy_confidencial', 'especialmente_protegido',
            ]);
        }
    }
}
