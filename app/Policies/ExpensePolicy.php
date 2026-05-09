<?php

namespace App\Policies;

use App\Models\Expense;
use App\Models\LegalCase;
use App\Models\User;

/**
 * Política de autorización para Expense (CLAUDE.md sec. 10).
 *
 * Los gastos siempre tienen `case_id` (no son globales del cliente como los
 * pagos). Por eso `view` exige acceso al caso vía CasePolicy.
 */
class ExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('finance.view');
    }

    public function view(User $user, Expense $expense): bool
    {
        if (! $user->can('finance.view')) {
            return false;
        }

        $case = $expense->case;

        return $case === null ? false : $user->can('view', $case);
    }

    public function create(User $user, ?LegalCase $case = null): bool
    {
        if (! $user->can('finance.update')) {
            return false;
        }

        if ($case === null) {
            return true;
        }

        return $user->can('view', $case);
    }

    public function update(User $user, Expense $expense): bool
    {
        if (! $user->can('finance.update')) {
            return false;
        }

        $case = $expense->case;

        return $case === null ? false : $user->can('view', $case);
    }

    public function delete(User $user, Expense $expense): bool
    {
        return $this->update($user, $expense);
    }
}
