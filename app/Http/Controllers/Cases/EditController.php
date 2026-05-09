<?php

namespace App\Http\Controllers\Cases;

use App\Enums\AuditAction;
use App\Enums\CasePriority;
use App\Enums\CaseStatus;
use App\Enums\ConfidentialityLevel;
use App\Enums\LegalArea;
use App\Http\Controllers\Controller;
use App\Models\LegalCase;
use App\Services\Security\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class EditController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(Request $request, LegalCase $case): Response
    {
        Gate::authorize('update', $case);

        $case->load(['client', 'responsible']);

        // I-1 Fase 3: abrir la edición de un caso reservado debe quedar trazado
        // (no solo el `show`). El admin que edita ve `notes`, `description`,
        // `subject` igual que en show.
        $level = $case->confidentiality_level instanceof ConfidentialityLevel
            ? $case->confidentiality_level
            : ConfidentialityLevel::tryFrom((string) $case->confidentiality_level);

        if ($level !== null && $level->isAtLeast(ConfidentialityLevel::MuyConfidencial)) {
            $this->audit->record(
                AuditAction::CaseViewedSensitive,
                $case,
                [],
                [],
                ['confidentiality_level' => $level->value, 'context' => 'edit'],
                $request->user()?->getKey(),
            );
        }

        return Inertia::render('cases/edit', [
            'case' => [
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
                'responsible_user_id' => $case->responsible_user_id,
                'client_id' => $case->client_id,
                'notes' => $case->notes,
                'has_access_password' => $case->hasAccessPassword(),
            ],
            'options' => [
                'legal_areas' => array_map(fn (LegalArea $a) => ['value' => $a->value, 'label' => $a->label()], LegalArea::cases()),
                'statuses' => array_map(fn (CaseStatus $s) => ['value' => $s->value, 'label' => $s->label()], CaseStatus::cases()),
                'priorities' => array_map(fn (CasePriority $p) => ['value' => $p->value, 'label' => $p->label()], CasePriority::cases()),
                'confidentiality_levels' => array_map(fn (ConfidentialityLevel $c) => ['value' => $c->value, 'label' => $c->label()], ConfidentialityLevel::cases()),
            ],
        ]);
    }
}
