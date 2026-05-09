<?php

namespace App\Policies;

use App\Models\LegalCase;
use App\Models\Provision;
use App\Models\User;

/**
 * Política de autorización para Provision (CLAUDE.md sec. 10).
 *
 * Combinación de dos vectores:
 *  1) Permiso `finance.*` (bloquea colaborador_externo y solo_lectura).
 *  2) Acceso al caso (CasePolicy::view) — un abogado nunca puede mirar
 *     finanzas de un caso que no es suyo, aunque tenga `finance.view`.
 *
 * Mutaciones (create/update/delete) requieren `finance.update`, que sólo
 * llevan admin/dirección/contabilidad. Abogado y administrativo SÓLO leen.
 */
class ProvisionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('finance.view');
    }

    public function view(User $user, Provision $provision): bool
    {
        if (! $user->can('finance.view')) {
            return false;
        }

        $case = $provision->case;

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

    public function update(User $user, Provision $provision): bool
    {
        if (! $user->can('finance.update')) {
            return false;
        }

        $case = $provision->case;

        return $case === null ? false : $user->can('view', $case);
    }

    public function delete(User $user, Provision $provision): bool
    {
        return $this->update($user, $provision);
    }
}
