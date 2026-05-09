<?php

namespace App\Policies;

use App\Models\LegalCase;
use App\Models\Proceeding;
use App\Models\User;

class ProceedingPolicy
{
    public function __construct(private readonly CasePolicy $casePolicy) {}

    public function viewAny(User $user, LegalCase $case): bool
    {
        return $this->casePolicy->view($user, $case);
    }

    public function create(User $user, LegalCase $case): bool
    {
        return $this->casePolicy->update($user, $case);
    }

    public function update(User $user, Proceeding $proceeding): bool
    {
        $case = $proceeding->legalCase()->withTrashed()->first();

        return $case !== null && $this->casePolicy->update($user, $case);
    }

    public function delete(User $user, Proceeding $proceeding): bool
    {
        return $this->update($user, $proceeding);
    }
}
