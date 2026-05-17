<?php

namespace App\Services\Email;

use App\Models\EmailAccount;

/**
 * Abstracción mínima del cliente de buzón. Permite mockear en tests
 * sin tocar IMAP y dejar la puerta abierta a un adapter OAuth Gmail
 * (Fase futura, ADR-0018) sin reescribir EmailSyncService.
 */
interface MailboxClientInterface
{
    /**
     * Comprueba que las credenciales son válidas conectando y
     * abriendo INBOX. No descarga mensajes. Devuelve la cantidad de
     * mensajes en INBOX.
     */
    public function testConnection(EmailAccount $account): int;

    /**
     * Devuelve los headers de los mensajes con UID > $sinceUid en
     * INBOX. Limita a `$limit` mensajes para no agotar memoria.
     *
     * @return list<MailboxHeader>
     */
    public function fetchHeadersSince(EmailAccount $account, ?int $sinceUid, int $limit): array;

    /**
     * Descarga el mensaje completo (cuerpo + adjuntos en disco) por
     * UID. La descarga se diferencia del fetch de headers para no
     * cargar adjuntos pesados durante el sync.
     */
    public function fetchMessageDetails(EmailAccount $account, int $uid): MailboxMessageDetails;

    /**
     * Descarga SOLO el cuerpo (texto + html) del mensaje por UID, sin
     * adjuntos. Se usa para la vista previa al abrir un email en la
     * bandeja interna — más liviano y rápido que `fetchMessageDetails`.
     *
     * @return array{text: ?string, html: ?string}
     */
    public function fetchMessageBody(EmailAccount $account, int $uid): array;

    /**
     * Activa o quita el flag `\Seen` del mensaje en el servidor IMAP.
     * `$seen = true` marca como leído, `false` como no leído.
     */
    public function markSeen(EmailAccount $account, int $uid, bool $seen): void;

    /**
     * Elimina el mensaje del servidor IMAP. Implementación: marca
     * flag `\Deleted` y dispara expunge sobre INBOX.
     */
    public function deleteMessage(EmailAccount $account, int $uid): void;
}
