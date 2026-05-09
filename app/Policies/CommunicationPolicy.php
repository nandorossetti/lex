<?php

namespace App\Policies;

use App\Enums\CommunicationVisibility;
use App\Enums\UserRole;
use App\Models\Communication;
use App\Models\LegalCase;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Política de autorización para `Communication` (CLAUDE.md sec. 5/10 Fase 5).
 *
 *  - admin recibe TODO via Gate::before (AppServiceProvider).
 *  - view: requiere ver el caso (CasePolicy::view). Si la comunicación es
 *    `confidencial`, además debe ser admin/dirección o el creador.
 *  - create: requiere `communications.create` + ver el caso.
 *  - update: requiere `communications.update` + ver el caso. Solo el creador
 *    puede editar dentro de la ventana `lex.communications.edit_window_hours`
 *    (default 24h). admin/dirección editan siempre.
 *  - delete: requiere `communications.delete` + ver el caso (matriz: solo
 *    admin/dirección lo tienen en el rol).
 */
class CommunicationPolicy
{
    public function view(User $user, Communication $communication): bool
    {
        $case = $communication->case;
        if ($case === null || ! $user->can('view', $case)) {
            return false;
        }

        $visibility = $communication->visibility instanceof CommunicationVisibility
            ? $communication->visibility
            : CommunicationVisibility::tryFrom((string) $communication->visibility);

        if ($visibility === CommunicationVisibility::Confidencial) {
            if ($user->hasAnyRole([UserRole::Admin->value, UserRole::Direccion->value])) {
                return true;
            }

            return (int) $communication->user_id === (int) $user->getKey();
        }

        return true;
    }

    public function create(User $user, LegalCase $case): bool
    {
        if (! $user->can('communications.create')) {
            return false;
        }

        return $user->can('view', $case);
    }

    public function update(User $user, Communication $communication): bool
    {
        if (! $user->can('communications.update')) {
            return false;
        }

        $case = $communication->case;
        if ($case === null || ! $user->can('view', $case)) {
            return false;
        }

        if ($user->hasAnyRole([UserRole::Admin->value, UserRole::Direccion->value])) {
            return true;
        }

        if ((int) $communication->user_id !== (int) $user->getKey()) {
            return false;
        }

        $window = (int) config('lex.communications.edit_window_hours', 24);

        $createdAt = $communication->created_at;
        if (! $createdAt instanceof Carbon && $createdAt !== null) {
            $createdAt = Carbon::parse((string) $createdAt);
        }

        if ($createdAt === null) {
            return false;
        }

        // Compara horas con precisión float para que ventanas pequeñas (1h)
        // funcionen aunque el test mueva el reloj 90 minutos.
        return $createdAt->diffInHours(now(), absolute: true) < $window;
    }

    public function delete(User $user, Communication $communication): bool
    {
        if (! $user->can('communications.delete')) {
            return false;
        }

        $case = $communication->case;

        return $case !== null && $user->can('view', $case);
    }
}
