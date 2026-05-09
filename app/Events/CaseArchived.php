<?php

namespace App\Events;

use App\Models\LegalCase;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class CaseArchived
{
    use Dispatchable;

    public function __construct(
        public readonly LegalCase $case,
        public readonly string $reason,
        public readonly ?User $actor = null,
    ) {}
}
