<?php

namespace App\Services\Email;

/**
 * DTO con cuerpo + adjuntos descargados para un mensaje concreto.
 */
final class MailboxMessageDetails
{
    /**
     * @param  list<MailboxAttachment>  $attachments
     */
    public function __construct(
        public readonly ?string $bodyText,
        public readonly ?string $bodyHtml,
        public readonly array $attachments,
    ) {}
}
