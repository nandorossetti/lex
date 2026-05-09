<?php

namespace App\Policies;

use App\Models\CaseParty;
use App\Models\LegalCase;
use App\Models\User;

/**
 * Política derivada de CasePolicy: para gestionar partes de un expediente
 * el usuario debe poder editar el expediente.
 */
class CasePartyPolicy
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

    public function update(User $user, CaseParty $party): bool
    {
        $case = $party->legalCase()->withTrashed()->first();

        return $case !== null && $this->casePolicy->update($user, $case);
    }

    public function delete(User $user, CaseParty $party): bool
    {
        return $this->update($user, $party);
    }
}
