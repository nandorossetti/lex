<?php

namespace App\Policies;

use App\Models\LegalCase;
use App\Models\Payment;
use App\Models\User;

/**
 * Política de autorización para Payment (CLAUDE.md sec. 10).
 *
 * Mismo patrón que ProvisionPolicy: requiere `finance.view` para lectura y
 * `finance.update` para mutaciones, y siempre exige acceso al caso vía
 * CasePolicy::view.
 */
class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('finance.view');
    }

    public function view(User $user, Payment $payment): bool
    {
        if (! $user->can('finance.view')) {
            return false;
        }

        $case = $payment->case;

        // Pago global del cliente sin caso asociado: lectura permitida si
        // tiene finance.view (la sección financiera global está restringida
        // a roles con finance.view).
        if ($case === null) {
            return true;
        }

        return $user->can('view', $case);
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

    public function update(User $user, Payment $payment): bool
    {
        if (! $user->can('finance.update')) {
            return false;
        }

        $case = $payment->case;

        if ($case === null) {
            return true;
        }

        return $user->can('view', $case);
    }

    public function delete(User $user, Payment $payment): bool
    {
        return $this->update($user, $payment);
    }
}
