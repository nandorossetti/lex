<?php

namespace App\Http\Controllers\Email;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\EmailMessage;
use App\Models\LegalCase;
use App\Services\Email\EmailAttachmentDownloader;
use App\Services\Email\MailboxClientInterface;
use App\Services\Security\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ShowController extends Controller
{
    public function __construct(
        private readonly MailboxClientInterface $mailbox,
        private readonly EmailAttachmentDownloader $downloader,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(Request $request, EmailMessage $email): Response
    {
        Gate::authorize('view', $email);

        $email->load([
            'account:id,label,email,user_id,imap_host,imap_port,imap_encryption,imap_username,imap_password_encrypted',
            'attachments',
            'case:id,number,title',
            'communication:id,case_id,subject',
        ]);

        $assignableCases = LegalCase::query()
            ->whereNull('archived_at')
            ->when(
                ! $request->user()->can('cases.viewAll'),
                fn ($q) => $q->where('responsible_user_id', $request->user()->getKey()),
            )
            ->orderByDesc('opened_at')
            ->limit(50)
            ->get(['id', 'number', 'title']);

        // Al entrar al detalle marcamos el mensaje como leído tanto
        // en local como en el servidor IMAP. Si IMAP falla por
        // cualquier motivo, seguimos: el estado local refleja la
        // intención del usuario y el sync siguiente reconciliará.
        if ($email->is_unread) {
            $email->update(['is_unread' => false]);
            try {
                $this->mailbox->markSeen($email->account, (int) $email->imap_uid, true);
                $this->audit->record(
                    AuditAction::EmailMarkedRead,
                    $email,
                    [],
                    ['is_unread' => false],
                    ['email_message_id' => $email->id, 'auto_on_view' => true],
                    $request->user()->getKey(),
                );
            } catch (Throwable $e) {
                Log::warning('IMAP: no se pudo marcar como leído en remoto', [
                    'email_message_id' => $email->id,
                    'class' => $e::class,
                    'error' => mb_substr($e->getMessage(), 0, 200),
                ]);
            }
        }

        // Una única conexión IMAP que trae cuerpo + adjuntos. Esto
        // funciona aunque el sync inicial no detectara los adjuntos
        // (el sync usa setFetchBody(false) por rapidez y webklex sólo
        // descubre el MIME al pedir el cuerpo completo).
        $body = ['text' => null, 'html' => null, 'error' => null];
        try {
            $details = $this->mailbox->fetchMessageDetails(
                $email->account,
                (int) $email->imap_uid,
            );
            $body['text'] = $details->bodyText;
            $body['html'] = $details->bodyHtml;

            if (! empty($details->attachments)) {
                $this->downloader->persistAttachments(
                    $email,
                    $details->attachments,
                );
                $email->load('attachments');
            }
        } catch (Throwable $e) {
            Log::warning('IMAP: fallo al cargar contenido del email', [
                'email_message_id' => $email->id,
                'class' => $e::class,
                'error' => mb_substr($e->getMessage(), 0, 200),
            ]);
            $body['error'] = 'No se ha podido cargar el contenido del email. '
                .'Se muestra una vista previa parcial.';
        }

        // Ocultamos credenciales del payload Inertia.
        $email->account->makeHidden(['imap_password_encrypted']);

        return Inertia::render('email/show', [
            'message' => $email,
            'body' => $body,
            'assignable_cases' => $assignableCases,
        ]);
    }
}
