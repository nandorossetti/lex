<?php

namespace App\Policies;

use App\Enums\ConfidentialityLevel;
use App\Enums\DocumentTypeEnum;
use App\Enums\UserRole;
use App\Models\Document;
use App\Models\LegalCase;
use App\Models\User;

/**
 * Política de autorización para `Document` (CLAUDE.md sec. 10 + Fase 4).
 *
 * Resumen:
 *  - admin recibe TODO via Gate::before (AppServiceProvider).
 *  - view/download: requiere ver el caso (delegando en CasePolicy::view) +
 *    permiso `documents.view`/`documents.download`. Restricciones extra:
 *      * Confidencialidad efectiva ≥ muy_confidencial → exige
 *        `cases.viewSensitive`.
 *      * Rol contabilidad sin admin → solo factura/justificante_pago.
 *  - create: requiere `documents.upload` + ver el caso. Si el usuario es
 *    contabilidad sin admin, el FormRequest filtra el `document_type`.
 *  - update: igual que create (subir versión nueva).
 *  - delete: solo admin/dirección.
 */
class DocumentPolicy
{
    public function view(User $user, Document $document): bool
    {
        if (! $user->can('documents.view')) {
            return false;
        }

        if (! $this->canSeeUnderlyingCase($user, $document)) {
            return false;
        }

        if ($this->blockedBySensitivity($user, $document)) {
            return false;
        }

        if ($this->blockedByAccountingScope($user, $document)) {
            return false;
        }

        return true;
    }

    public function download(User $user, Document $document): bool
    {
        if (! $user->can('documents.download')) {
            return false;
        }

        // Reaprovecha la cadena de view (que ya cubre confidencialidad y caso).
        if (! $user->can('documents.view')) {
            return false;
        }

        if (! $this->canSeeUnderlyingCase($user, $document)) {
            return false;
        }

        if ($this->blockedBySensitivity($user, $document)) {
            return false;
        }

        if ($this->blockedByAccountingScope($user, $document)) {
            return false;
        }

        return true;
    }

    public function create(User $user, LegalCase $case): bool
    {
        if (! $user->can('documents.upload')) {
            return false;
        }

        return $user->can('view', $case);
    }

    public function update(User $user, Document $document): bool
    {
        if (! $user->can('documents.upload')) {
            return false;
        }

        if (! $this->canSeeUnderlyingCase($user, $document)) {
            return false;
        }

        if ($this->blockedBySensitivity($user, $document)) {
            return false;
        }

        if ($this->blockedByAccountingScope($user, $document)) {
            return false;
        }

        return true;
    }

    public function delete(User $user, Document $document): bool
    {
        return $user->hasAnyRole([
            UserRole::Admin->value,
            UserRole::Direccion->value,
        ]);
    }

    // -----------------------------------------------------------------
    // Helpers privados
    // -----------------------------------------------------------------

    /**
     * Reusa CasePolicy::view: delega la decisión "puede ver este caso?" en la
     * policy del caso, así heredamos el filtro contextual (responsable_user_id
     * para abogado / colaborador_externo) sin duplicar lógica.
     */
    private function canSeeUnderlyingCase(User $user, Document $document): bool
    {
        $case = $document->case;
        if ($case === null) {
            // Documento huérfano de caso (asociado solo a cliente): no aplica
            // restricción contextual de caso. Se sigue evaluando el resto.
            return true;
        }

        return $user->can('view', $case);
    }

    /**
     * Bloquea el acceso si la confidencialidad efectiva es ≥ muy_confidencial
     * y el usuario no tiene `cases.viewSensitive`.
     */
    private function blockedBySensitivity(User $user, Document $document): bool
    {
        $effective = $document->effectiveConfidentiality();

        if (! $effective->isAtLeast(ConfidentialityLevel::MuyConfidencial)) {
            return false;
        }

        return ! $user->can('cases.viewSensitive');
    }

    /**
     * Restricción funcional Contabilidad: si el usuario es ÚNICAMENTE
     * contabilidad (no es admin/dirección/etc.), solo puede ver/descargar/
     * subir documentos financieros (factura, justificante_pago).
     */
    private function blockedByAccountingScope(User $user, Document $document): bool
    {
        if (! $user->hasRole(UserRole::Contabilidad->value)) {
            return false;
        }

        // Si tiene además rol admin/dirección, no aplica la restricción.
        if ($user->hasAnyRole([UserRole::Admin->value, UserRole::Direccion->value])) {
            return false;
        }

        $allowed = [
            DocumentTypeEnum::Factura->value,
            DocumentTypeEnum::JustificantePago->value,
        ];

        $type = $document->document_type instanceof DocumentTypeEnum
            ? $document->document_type->value
            : (string) $document->document_type;

        return ! in_array($type, $allowed, true);
    }
}
