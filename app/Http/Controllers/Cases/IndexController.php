<?php

namespace App\Http\Controllers\Cases;

use App\Enums\CasePriority;
use App\Enums\CaseStatus;
use App\Enums\ConfidentialityLevel;
use App\Enums\LegalArea;
use App\Http\Controllers\Controller;
use App\Models\LegalCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class IndexController extends Controller
{
    public function __invoke(Request $request): Response
    {
        Gate::authorize('viewAny', LegalCase::class);

        $perPage = (int) min(100, max(10, (int) $request->integer('per_page', 25)));
        $user = $request->user();

        $query = LegalCase::query()
            ->with(['client:id,name,surname,business_name,type', 'responsible:id,name,email'])
            ->search($request->string('q')->toString())
            ->filterByStatus($request->string('status')->toString() ?: null)
            ->filterByLegalArea($request->string('legal_area')->toString() ?: null)
            ->filterByResponsible($request->integer('responsible') ?: null);

        // Restricción contextual para roles "scoped" (abogado, colaborador_externo)
        // sin viewAll: solo casos donde son responsables.
        if ($user !== null
            && ! $user->can('cases.viewAll')
            && $user->hasAnyRole(['abogado', 'colaborador_externo'])
        ) {
            $query->where('responsible_user_id', $user->getKey());
        }

        // Confidencialidad: si no puede ver sensibles, los excluimos del listado.
        if ($user !== null && ! $user->can('cases.viewSensitive')) {
            $query->whereNotIn('confidentiality_level', [
                ConfidentialityLevel::MuyConfidencial->value,
                ConfidentialityLevel::EspecialmenteProtegido->value,
            ]);
        }

        // Archivado: por defecto se omiten, salvo `archived=1`.
        $includeArchived = $request->boolean('archived');
        if (! $includeArchived) {
            $query->whereNull('archived_at');
        }

        $paginator = $query
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (LegalCase $c) => $this->row($c));

        // Inertia: estructuramos el listado como { data, meta, links } para
        // que las pruebas y el frontend dependan de un contrato estable.
        $cases = [
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'from' => $paginator->firstItem(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'to' => $paginator->lastItem(),
                'total' => $paginator->total(),
                'path' => $paginator->path(),
            ],
            'links' => $paginator->linkCollection()->toArray(),
        ];

        return Inertia::render('cases/index', [
            'cases' => $cases,
            'filters' => [
                'q' => (string) $request->string('q'),
                'legal_area' => (string) $request->string('legal_area'),
                'status' => (string) $request->string('status'),
                'responsible' => $request->integer('responsible') ?: null,
                'archived' => $includeArchived,
            ],
            'options' => $this->options(),
            'permissions' => [
                'canCreate' => $user?->can('cases.create') === true,
                'canViewAll' => $user?->can('cases.viewAll') === true,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(LegalCase $c): array
    {
        return [
            'id' => $c->id,
            'number' => $c->number,
            'title' => $c->title,
            'legal_area' => $c->legal_area instanceof LegalArea ? $c->legal_area->value : $c->legal_area,
            'status' => $c->status instanceof CaseStatus ? $c->status->value : $c->status,
            'priority' => $c->priority instanceof CasePriority ? $c->priority->value : $c->priority,
            'confidentiality_level' => $c->confidentiality_level instanceof ConfidentialityLevel
                ? $c->confidentiality_level->value
                : $c->confidentiality_level,
            'opened_at' => optional($c->opened_at)->toDateString(),
            'archived_at' => optional($c->archived_at)->toIso8601String(),
            'client' => $c->client ? [
                'id' => $c->client->id,
                'display_name' => $c->client->display_name ?? null,
            ] : null,
            'responsible' => $c->responsible ? [
                'id' => $c->responsible->id,
                'name' => $c->responsible->name,
            ] : null,
        ];
    }

    /**
     * @return array<string, array<int, array{value: string, label: string}>>
     */
    private function options(): array
    {
        return [
            'legal_areas' => array_map(fn (LegalArea $a) => ['value' => $a->value, 'label' => $a->label()], LegalArea::cases()),
            'statuses' => array_map(fn (CaseStatus $s) => ['value' => $s->value, 'label' => $s->label()], CaseStatus::cases()),
            'priorities' => array_map(fn (CasePriority $p) => ['value' => $p->value, 'label' => $p->label()], CasePriority::cases()),
            'confidentiality_levels' => array_map(fn (ConfidentialityLevel $c) => ['value' => $c->value, 'label' => $c->label()], ConfidentialityLevel::cases()),
        ];
    }
}
