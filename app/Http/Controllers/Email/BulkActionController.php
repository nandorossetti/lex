<?php

namespace App\Http\Controllers\Email;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\EmailMessage;
use App\Services\Email\MailboxClientInterface;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Acciones masivas sobre emails: marcar leído / no leído / eliminar.
 * Cada cambio se replica al servidor IMAP del usuario (flags `\Seen`
 * y `\Deleted` + expunge).
 *
 * Si una operación IMAP individual falla (UID ya borrado en remoto,
 * timeout, etc.), se registra en log y se sigue con los demás
 * mensajes; nunca se aborta la acción entera por uno suelto.
 */
class BulkActionController extends Controller
{
    public function __construct(
        private readonly MailboxClientInterface $client,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can('email.use'), 403);

        $validated = $request->validate([
            'action' => ['required', Rule::in(['mark_read', 'mark_unread', 'delete'])],
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
        ]);

        // Solo emails propios del usuario actual — defensa en profundidad
        // adicional a la policy individual.
        $messages = EmailMessage::query()
            ->with('account')
            ->whereIn('id', $validated['ids'])
            ->whereHas('account', fn ($q) => $q->where('user_id', $request->user()->getKey()))
            ->get();

        $ok = 0;
        $failed = 0;

        foreach ($messages as $message) {
            try {
                match ($validated['action']) {
                    'mark_read' => $this->markRead($message, true, $request),
                    'mark_unread' => $this->markRead($message, false, $request),
                    'delete' => $this->deleteOne($message, $request),
                };
                $ok++;
            } catch (Throwable $e) {
                $failed++;
                Log::warning('IMAP: acción bulk fallida', [
                    'email_message_id' => $message->id,
                    'action' => $validated['action'],
                    'class' => $e::class,
                    'error' => mb_substr($e->getMessage(), 0, 200),
                ]);
            }
        }

        $message = match ($validated['action']) {
            'mark_read' => sprintf('%d marcados como leídos.', $ok),
            'mark_unread' => sprintf('%d marcados como no leídos.', $ok),
            'delete' => sprintf('%d eliminados.', $ok),
        };

        if ($failed > 0) {
            $message .= sprintf(' %d fallaron — consulta el log.', $failed);
        }

        return back()->with('status', $message);
    }

    private function markRead(EmailMessage $message, bool $read, Request $request): void
    {
        Gate::authorize('view', $message);

        $this->client->markSeen(
            $message->account,
            (int) $message->imap_uid,
            $read,
        );

        $message->update(['is_unread' => ! $read]);

        $this->audit->record(
            $read ? AuditAction::EmailMarkedRead : AuditAction::EmailMarkedUnread,
            $message,
            [],
            ['is_unread' => ! $read],
            ['email_message_id' => $message->id],
            $request->user()->getKey(),
        );
    }

    private function deleteOne(EmailMessage $message, Request $request): void
    {
        Gate::authorize('delete', $message);

        $this->client->deleteMessage(
            $message->account,
            (int) $message->imap_uid,
        );

        $payload = [
            'email_message_id' => $message->id,
            'imap_uid' => $message->imap_uid,
            'subject' => $message->subject,
        ];

        // El record local se borra también: el sync incremental no lo
        // recreará porque ya no existe en INBOX (last_synced_uid no
        // baja).
        $message->delete();

        $this->audit->record(
            AuditAction::EmailDeleted,
            $message,
            [],
            [],
            $payload,
            $request->user()->getKey(),
        );
    }
}
