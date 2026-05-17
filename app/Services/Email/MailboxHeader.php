<?php

namespace App\Services\Email;

use Carbon\CarbonImmutable;

/**
 * DTO de los headers básicos de un mensaje IMAP. Lo que necesitamos
 * para mostrar la bandeja sin descargar cuerpo ni adjuntos.
 */
final class MailboxHeader
{
    /**
     * @param  array<int, array{name: ?string, email: string}>  $to
     * @param  array<int, array{name: ?string, email: string}>  $cc
     * @param  array<string, mixed>  $rawHeaders
     */
    public function __construct(
        public readonly int $uid,
        public readonly ?int $uidValidity,
        public readonly ?string $messageIdHeader,
        public readonly ?string $subject,
        public readonly ?string $fromEmail,
        public readonly ?string $fromName,
        public readonly array $to,
        public readonly array $cc,
        public readonly ?CarbonImmutable $sentAt,
        public readonly ?CarbonImmutable $receivedAt,
        public readonly ?string $bodyPreview,
        public readonly int $attachmentsCount,
        public readonly bool $isUnread = true,
        public readonly array $rawHeaders = [],
    ) {}
}
