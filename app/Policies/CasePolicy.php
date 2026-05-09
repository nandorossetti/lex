<?php

namespace App\Policies;

use App\Enums\ConfidentialityLevel;
use App\Enums\UserRole;
use App\Models\LegalCase;
use App\Models\User;

/**
 * Política de autorización para LegalCase (CLAUDE.md sec. 10).
 *
 * Resumen:
 *  - admin recibe TODO via Gate::before (AppServiceProvider).
 *  - viewAny: cualquier rol con `cases.viewAny`.
 *  - view: requiere `cases.view`. Si el caso es muy_confidencial o
 *    especialmente_protegido, requiere también `cases.viewSensitive`.
 *  - Restricción contextual ÚNICAMENTE para `abogado` y `colaborador_externo`:
 *    sin `cases.viewAll`, solo pueden ver/editar/archivar casos donde son
 *    responsable. El resto de roles internos (administrativo, contabilidad,
 *    solo_lectura, dirección…) opera por permiso plano.
 *  - delete: requiere `cases.delete` (admin/dirección).
 */
class CasePolicy
{
    /** Roles a los que se aplica la restricción contextual de "soy responsable". */
    private const SCOPED_ROLES = [
        UserRole::Abogado->value,
        UserRole::ColaboradorExterno->value,
    ];

    public function viewAny(User $user): bool
    {
        return $user->can('cases.viewAny');
    }

    public function view(User $user, LegalCase $case): bool
    {
        if (! $user->can('cases.view')) {
            return false;
        }

        if ($this->blockedBySensitivity($user, $case)) {
            return false;
        }

        return $this->passesContextualScope($user, $case);
    }

    public function create(User $user): bool
    {
        return $user->can('cases.create');
    }

    public function update(User $user, LegalCase $case): bool
    {
        if (! $user->can('cases.update')) {
            return false;
        }

        if ($this->blockedBySensitivity($user, $case)) {
            return false;
        }

        return $this->passesContextualScope($user, $case);
    }

    public function archive(User $user, LegalCase $case): bool
    {
        if (! $user->can('cases.archive')) {
            return false;
        }

        if ($this->blockedBySensitivity($user, $case)) {
            return false;
        }

        return $this->passesContextualScope($user, $case);
    }

    public function delete(User $user, LegalCase $case): bool
    {
        return $user->can('cases.delete');
    }

    public function viewAll(User $user): bool
    {
        return $user->can('cases.viewAll');
    }

    public function viewSensitive(User $user): bool
    {
        return $user->can('cases.viewSensitive');
    }

    /**
     * Bloquea acceso a expedientes muy_confidencial / especialmente_protegido
     * cuando el usuario no tiene `cases.viewSensitive`.
     */
    private function blockedBySensitivity(User $user, LegalCase $case): bool
    {
        $level = $case->confidentiality_level instanceof ConfidentialityLevel
            ? $case->confidentiality_level
            : ConfidentialityLevel::tryFrom((string) $case->confidentiality_level);

        if ($level === null) {
            return false;
        }

        if (! $level->isAtLeast(ConfidentialityLevel::MuyConfidencial)) {
            return false;
        }

        return ! $user->can('cases.viewSensitive');
    }

    /**
     * Para roles "scoped" (abogado, colaborador_externo) exige ser
     * `responsible_user_id`; el resto de roles pasan sin filtro contextual.
     */
    private function passesContextualScope(User $user, LegalCase $case): bool
    {
        if ($user->can('cases.viewAll')) {
            return true;
        }

        if (! $user->hasAnyRole(self::SCOPED_ROLES)) {
            return true;
        }

        return $case->responsible_user_id !== null
            && (int) $case->responsible_user_id === (int) $user->getKey();
    }
}
