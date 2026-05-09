<?php

namespace App\Events;

use App\Models\LegalCase;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class CaseCreated
{
    use Dispatchable;

    public function __construct(
        public readonly LegalCase $case,
        public readonly ?User $actor = null,
    ) {}
}
