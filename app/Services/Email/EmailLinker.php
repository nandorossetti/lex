<?php

namespace App\Services\Email;

use App\Enums\AuditAction;
use App\Enums\CommunicationDirection;
use App\Enums\CommunicationType;
use App\Enums\CommunicationVisibility;
use App\Enums\ConfidentialityLevel;
use App\Enums\DocumentStatus;
use App\Enums\DocumentTypeEnum;
use App\Enums\EmailMessageStatus;
use App\Enums\OcrStatus;
use App\Models\Communication;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\EmailMessage;
use App\Models\LegalCase;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Vincula un email a un expediente: garantiza que cuerpo y adjuntos
 * están descargados, crea una `Communication` con el cuerpo como
 * resumen, y (opcionalmente) un `Document` por adjunto reutilizando
 * el binario ya en disco.
 *
 * La descarga de adjuntos vive en `EmailAttachmentDownloader` — aquí
 * solo se promocionan al gestor documental, sin doble fetch IMAP.
 *
 * Idempotencia: si el email ya está vinculado a este caso, devolvemos
 * la Communication existente sin tocar nada.
 */
class EmailLinker
{
    public function __construct(
        private readonly MailboxClientInterface $client,
        private readonly EmailAttachmentDownloader $downloader,
        private readonly AuditLogger $audit,
    ) {}

    public function link(
        EmailMessage $message,
        LegalCase $case,
        User $user,
        bool $promoteAttachments,
    ): Communication {
        $message->loadMissing(['account', 'attachments']);

        // Idempotencia.
        if (
            $message->status === EmailMessageStatus::Vinculado
            && $message->communication_id !== null
            && $message->case_id === $case->id
        ) {
            return $message->communication;
        }

        // Garantiza que los binarios están en disco.
        $this->downloader->ensureDownloaded($message);
        $message->load('attachments');

        // Cuerpo (texto + html) para el resumen de la comunicación —
        // sin adjuntos, más liviano.
        $body = $this->client->fetchMessageBody(
            $message->account,
            (int) $message->imap_uid,
        );

        return DB::transaction(function () use ($message, $case, $user, $body, $promoteAttachments) {
            $communication = Communication::create([
                'case_id' => $case->id,
                'user_id' => $user->getKey(),
                'type' => CommunicationType::Email->value,
                'direction' => CommunicationDirection::Entrante->value,
                'occurred_at' => $message->received_at ?? $message->sent_at ?? now(),
                'subject' => $message->subject !== null
                    ? mb_substr($message->subject, 0, 255)
                    : '(email sin asunto)',
                'summary' => $this->buildSummary($body, $message),
                // Preserva el HTML original cuando el email viene en
                // ese formato — el timeline del expediente lo
                // renderiza en un iframe sandbox.
                'body_html' => $body['html'] ?: null,
                'visibility' => CommunicationVisibility::Interna->value,
            ]);

            $promotedDocuments = [];

            foreach ($message->attachments as $attachment) {
                if (
                    ! $promoteAttachments
                    || $attachment->is_inline
                    || $attachment->document_id !== null
                    || $attachment->storage_path === null
                ) {
                    continue;
                }

                $document = Document::create([
                    'case_id' => $case->id,
                    'uploaded_by' => $user->getKey(),
                    'title' => mb_substr($attachment->filename, 0, 255),
                    'original_filename' => $attachment->filename,
                    'storage_disk' => $attachment->storage_disk,
                    'storage_path' => $attachment->storage_path,
                    'mime_type' => $attachment->mime_type,
                    'size_bytes' => $attachment->size_bytes,
                    'checksum' => $attachment->checksum,
                    'document_type' => DocumentTypeEnum::Comunicacion->value,
                    'status' => DocumentStatus::Recibido->value,
                    'confidentiality_level' => ConfidentialityLevel::Normal->value,
                    'document_date' => ($message->received_at ?? $message->sent_at)?->toDateString(),
                    'ocr_status' => OcrStatus::Pending->value,
                    'current_version' => 1,
                    'metadata' => [
                        'source' => 'email',
                        'email_message_id' => $message->id,
                        'email_account_id' => $message->email_account_id,
                        'from' => $message->from_email,
                    ],
                ]);

                DocumentVersion::create([
                    'document_id' => $document->id,
                    'version' => 1,
                    'uploaded_by' => $user->getKey(),
                    'storage_disk' => $attachment->storage_disk,
                    'storage_path' => $attachment->storage_path,
                    'mime_type' => $attachment->mime_type,
                    'size_bytes' => $attachment->size_bytes,
                    'checksum' => $attachment->checksum,
                    'change_note' => 'Versión inicial (adjunto de email).',
                ]);

                $attachment->update(['document_id' => $document->id]);
                $promotedDocuments[] = $document->id;
            }

            $message->update([
                'status' => EmailMessageStatus::Vinculado->value,
                'case_id' => $case->id,
                'communication_id' => $communication->id,
                'linked_by' => $user->getKey(),
                'linked_at' => now(),
                'attachments_count' => $message->attachments()->count(),
                'has_attachments' => $message->attachments()->exists(),
            ]);

            $this->audit->record(
                AuditAction::EmailLinkedToCase,
                $message,
                [],
                ['case_id' => $case->id],
                [
                    'email_message_id' => $message->id,
                    'case_number' => $case->number,
                    'communication_id' => $communication->id,
                    'promoted_documents' => $promotedDocuments,
                ],
                $user->getKey(),
            );

            return $communication;
        });
    }

    /**
     * @param  array{text: ?string, html: ?string}  $body
     */
    private function buildSummary(array $body, EmailMessage $message): string
    {
        $text = $body['text']
            ?? ($body['html'] !== null ? strip_tags($body['html']) : '');

        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $text));

        $header = sprintf(
            'De: %s <%s>',
            $message->from_name ?? '',
            $message->from_email ?? '(desconocido)',
        );

        return mb_substr($header."\n\n".$text, 0, 4000);
    }
}
