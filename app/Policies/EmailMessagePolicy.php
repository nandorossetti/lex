<?php

namespace App\Policies;

use App\Models\EmailMessage;
use App\Models\User;

/**
 * Solo el dueño de la cuenta IMAP puede ver, vincular o ignorar sus
 * emails. Sin lectura cruzada entre usuarios. Admin pasa por
 * Gate::before.
 */
class EmailMessagePolicy
{
    public function view(User $user, EmailMessage $message): bool
    {
        return $user->can('email.use') && $this->isOwner($user, $message);
    }

    public function link(User $user, EmailMessage $message): bool
    {
        return $this->view($user, $message);
    }

    public function ignore(User $user, EmailMessage $message): bool
    {
        return $this->view($user, $message);
    }

    public function delete(User $user, EmailMessage $message): bool
    {
        return $this->view($user, $message);
    }

    public function downloadAttachment(User $user, EmailMessage $message): bool
    {
        return $this->view($user, $message);
    }

    private function isOwner(User $user, EmailMessage $message): bool
    {
        $accountUserId = $message->account?->user_id ?? $message->loadMissing('account')->account?->user_id;

        // Comparación robusta: el dueño legítimo no debe quedar fuera por
        // una diferencia de tipo (int vs string) en el identificador.
        return $accountUserId !== null && (int) $accountUserId === (int) $user->getKey();
    }
}
