<?php

namespace Tests\Support;

use App\Models\EmailAccount;
use App\Services\Email\MailboxClientInterface;
use App\Services\Email\MailboxHeader;
use App\Services\Email\MailboxMessageDetails;

/**
 * Implementación in-memory del MailboxClientInterface para tests.
 * Permite preparar headers + detalles sin tocar IMAP real.
 */
class FakeMailboxClient implements MailboxClientInterface
{
    public int $inboxCount = 0;

    /** @var list<MailboxHeader> */
    public array $headers = [];

    /** @var array<int, MailboxMessageDetails> */
    public array $detailsByUid = [];

    public function testConnection(EmailAccount $account): int
    {
        return $this->inboxCount;
    }

    public function fetchHeadersSince(EmailAccount $account, ?int $sinceUid, int $limit): array
    {
        $filtered = array_values(array_filter(
            $this->headers,
            fn (MailboxHeader $h) => $sinceUid === null || $h->uid > $sinceUid,
        ));

        return array_slice($filtered, 0, $limit);
    }

    public function fetchMessageDetails(EmailAccount $account, int $uid): MailboxMessageDetails
    {
        if (! isset($this->detailsByUid[$uid])) {
            throw new \RuntimeException('Fake: UID no preparado: '.$uid);
        }

        return $this->detailsByUid[$uid];
    }

    /** @var array<int, bool> */
    public array $seenFlags = [];

    /** @var list<int> */
    public array $deletedUids = [];

    public function markSeen(EmailAccount $account, int $uid, bool $seen): void
    {
        $this->seenFlags[$uid] = $seen;
    }

    public function deleteMessage(EmailAccount $account, int $uid): void
    {
        $this->deletedUids[] = $uid;
    }

    public function fetchMessageBody(EmailAccount $account, int $uid): array
    {
        if (! isset($this->detailsByUid[$uid])) {
            throw new \RuntimeException('Fake: UID no preparado: '.$uid);
        }

        $details = $this->detailsByUid[$uid];

        return [
            'text' => $details->bodyText,
            'html' => $details->bodyHtml,
        ];
    }
}
