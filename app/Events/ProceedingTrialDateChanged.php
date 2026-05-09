<?php

namespace App\Events;

use App\Models\Proceeding;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Disparado cuando `proceedings.trial_date` cambia. Fase 6 lo consume para
 * recalcular recordatorios. En Fase 3 no hay listener todavía.
 */
class ProceedingTrialDateChanged
{
    use Dispatchable;

    public function __construct(
        public readonly Proceeding $proceeding,
        public readonly mixed $oldDate,
        public readonly mixed $newDate,
    ) {}
}
