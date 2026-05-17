<?php

namespace App\Services\Email;

final class MailboxAttachment
{
    public function __construct(
        public readonly string $filename,
        public readonly string $mimeType,
        public readonly int $sizeBytes,
        public readonly ?string $contentId,
        public readonly bool $isInline,
        public readonly string $content,
    ) {}
}
