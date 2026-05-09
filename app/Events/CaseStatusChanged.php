<?php

namespace App\Events;

use App\Enums\CaseStatus;
use App\Models\LegalCase;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class CaseStatusChanged
{
    use Dispatchable;

    public function __construct(
        public readonly LegalCase $case,
        public readonly CaseStatus $from,
        public readonly CaseStatus $to,
        public readonly ?User $actor = null,
    ) {}
}
