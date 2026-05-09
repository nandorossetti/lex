<?php

namespace App\Http\Controllers\Reports;

use App\Enums\CaseStatus;
use App\Enums\EventType;
use App\Enums\LegalArea;
use App\Enums\ProvisionStatus;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\LegalCase;
use App\Models\Payment;
use App\Models\Provision;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Informes globales (Fase 8 / CLAUDE.md sec. 8).
 *
 * Reglas:
 *  - admin/dirección ven el reporte completo (`canViewAll = true`).
 *  - abogado ve solo sus casos.
 *  - colaborador_externo y solo_lectura sin `cases.viewAny` reciben 403.
 *  - Los importes solo se exponen a roles con `finance.view`.
 *  - No filtra datos sensibles: los casos muy_confidencial+ se excluyen para
 *    quien no tenga `cases.viewSensitive`.
 */
class IndexController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_if($user === null, 401);

        // Acceso: requiere al menos `cases.viewAny` o ser admin/dirección.
        // colaborador_externo y solo_lectura sin viewAny quedan fuera.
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
        $from = $request->date('from') ?? now()->startOfYear();
        $to = $request->date('to') ?? now()->endOfDay();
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
            'cases_by_status' => $this->countByStatus($caseScope),
            'cases_by_legal_area' => $this->countByLegalArea($caseScope),
            'cases_by_responsible' => $this->countByResponsible($caseScope),
            'upcoming_trials' => $this->upcomingTrials($user, $canViewAll, $canViewSensitive),
            'critical_deadlines' => $this->criticalDeadlines($user, $canViewAll, $canViewSensitive),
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
     * @param  Builder<LegalCase>  $base
     * @return array<int, array<string, mixed>>
     */
    private function countByStatus(Builder $base): array
    {
        // Bypass Eloquent casts (status es enum) usando query builder bruto.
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
            ->where('due_at', '<=', now()->addDays(15))
            ->orderBy('due_at')
            ->with(['case:id,number,title,confidentiality_level,responsible_user_id', 'assignee:id,name']);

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

        // Total y conteo.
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
}
