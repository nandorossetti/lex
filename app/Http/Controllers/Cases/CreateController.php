<?php

namespace App\Http\Controllers\Cases;

use App\Enums\CasePriority;
use App\Enums\CaseStatus;
use App\Enums\ConfidentialityLevel;
use App\Enums\LegalArea;
use App\Http\Controllers\Controller;
use App\Models\LegalCase;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CreateController extends Controller
{
    public function __invoke(): Response
    {
        Gate::authorize('create', LegalCase::class);

        return Inertia::render('cases/create', [
            'options' => [
                'legal_areas' => array_map(fn (LegalArea $a) => ['value' => $a->value, 'label' => $a->label()], LegalArea::cases()),
                'statuses' => array_map(fn (CaseStatus $s) => ['value' => $s->value, 'label' => $s->label()], CaseStatus::cases()),
                'priorities' => array_map(fn (CasePriority $p) => ['value' => $p->value, 'label' => $p->label()], CasePriority::cases()),
                'confidentiality_levels' => array_map(fn (ConfidentialityLevel $c) => ['value' => $c->value, 'label' => $c->label()], ConfidentialityLevel::cases()),
            ],
        ]);
    }
}
