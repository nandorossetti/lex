<?php

namespace App\Services\Email;

use App\Enums\AuditAction;
use App\Enums\EmailMessageStatus;
use App\Models\EmailAccount;
use App\Models\EmailAttachment;
use App\Models\EmailMessage;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sincroniza una cuenta IMAP a la bandeja interna. Solo trae headers
 * (sin cuerpo ni adjuntos) — el binario se descarga al vincular.
 *
 * Estrategia incremental: usamos `last_synced_uid` para pedir
 * únicamente los UIDs posteriores al último visto. Si la uidvalidity
 * cambia (raro, equivale a "se reescribió la carpeta"), reseteamos el
 * cursor y volvemos a empezar desde los más recientes.
 */
class EmailSyncService
{
    public const DEFAULT_LIMIT = 100;

    public function __construct(
        private readonly MailboxClientInterface $client,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{fetched: int, new: int}
     */
    public function syncAccount(EmailAccount $account, int $limit = self::DEFAULT_LIMIT): array
    {
        try {
            $headers = $this->client->fetchHeadersSince(
                $account,
                $account->last_synced_uid,
                $limit,
            );
        } catch (Throwable $e) {
            // Stack trace completo solo en log: la UI recibe un mensaje
            // corto. Esto permite diagnosticar errores raros de IMAP
            // sin filtrar detalles del servidor a la pantalla.
            Log::error('IMAP sync falló', [
                'account_id' => $account->id,
                'error' => $e->getMessage(),
                'class' => $e::class,
                'trace' => $e->getTraceAsString(),
            ]);
            $account->update([
                'last_sync_error' => mb_substr($e->getMessage(), 0, 480),
            ]);
            throw $e;
        }

        $newCount = 0;
        $insertErrors = 0;
        $maxUid = $account->last_synced_uid ?? 0;

        // Cada mensaje se inserta en SU PROPIA transacción. Si uno
        // falla (constraint, payload raro, encoding…), no arrastra a
        // los demás. Antes una sola transacción global hacía rollback
        // entero a la mínima excepción y el sync acababa con 0
        // registros pese a haber traído los headers.
        foreach ($headers as $header) {
            if ($header->uid > $maxUid) {
                $maxUid = $header->uid;
            }

            $existing = EmailMessage::query()
                ->where('email_account_id', $account->id)
                ->where(function ($q) use ($header) {
                    $q->where('imap_uid', $header->uid);
                    if ($header->messageIdHeader !== null) {
                        $q->orWhere('message_id_header', $header->messageIdHeader);
                    }
                })
                ->first();

            if ($existing !== null) {
                // El mensaje ya existe; refrescamos solo el flag de
                // lectura por si cambió en el servidor (otro cliente
                // lo abrió). No tocamos el resto para no pisar el
                // estado interno (vinculado, ignorado…).
                if ($existing->is_unread !== $header->isUnread) {
                    $existing->update(['is_unread' => $header->isUnread]);
                }

                continue;
            }

            try {
                DB::transaction(function () use ($account, $header) {
                    $message = EmailMessage::create([
                        'email_account_id' => $account->id,
                        'message_id_header' => $header->messageIdHeader,
                        'imap_uid' => $header->uid,
                        'uid_validity' => $header->uidValidity,
                        'subject' => $header->subject !== null
                            ? mb_substr($header->subject, 0, 1000)
                            : null,
                        'from_email' => $header->fromEmail !== null
                            ? mb_substr($header->fromEmail, 0, 255)
                            : null,
                        'from_name' => $header->fromName !== null
                            ? mb_substr($header->fromName, 0, 255)
                            : null,
                        'to_addresses' => $header->to,
                        'cc_addresses' => $header->cc,
                        'sent_at' => $header->sentAt,
                        'received_at' => $header->receivedAt ?? now(),
                        'body_preview' => $header->bodyPreview,
                        'has_attachments' => $header->attachmentsCount > 0,
                        'attachments_count' => $header->attachmentsCount,
                        'is_unread' => $header->isUnread,
                        'status' => EmailMessageStatus::Pendiente->value,
                        // raw_headers pueden contener objetos que no son
                        // serializables a JSON limpios — se guarda en otra
                        // fase si se necesita; aquí null evita
                        // QueryException por payload no serializable.
                        'raw_headers' => null,
                    ]);

                    for ($i = 0; $i < $header->attachmentsCount; $i++) {
                        EmailAttachment::create([
                            'email_message_id' => $message->id,
                            'filename' => 'attachment-'.($i + 1).'.bin',
                            'mime_type' => 'application/octet-stream',
                            'size_bytes' => 0,
                            'is_inline' => false,
                        ]);
                    }
                });

                $newCount++;
            } catch (Throwable $insertError) {
                $insertErrors++;
                Log::warning('IMAP: error al persistir mensaje', [
                    'account_id' => $account->id,
                    'uid' => $header->uid,
                    'message_id' => $header->messageIdHeader,
                    'class' => $insertError::class,
                    'error' => mb_substr($insertError->getMessage(), 0, 300),
                ]);
            }
        }

        $account->update([
            'last_synced_at' => now(),
            'last_synced_uid' => $maxUid > 0 ? $maxUid : $account->last_synced_uid,
            'last_sync_error' => null,
        ]);

        Log::info('IMAP sync — persistencia', [
            'account_id' => $account->id,
            'inserted' => $newCount,
            'errors' => $insertErrors,
        ]);

        $this->audit->record(
            AuditAction::EmailSynced,
            $account,
            [],
            [],
            [
                'account_id' => $account->id,
                'fetched' => count($headers),
                'new' => $newCount,
                'last_uid' => $maxUid,
            ],
            $account->user_id,
        );

        return ['fetched' => count($headers), 'new' => $newCount];
    }
}
