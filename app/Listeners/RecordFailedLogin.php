<?php

namespace App\Listeners;

use App\Enums\AuditAction;
use App\Services\Security\AuditLogger;
use Illuminate\Auth\Events\Failed;

class RecordFailedLogin
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function handle(Failed $event): void
    {
        $email = is_array($event->credentials) ? ($event->credentials['email'] ?? null) : null;

        $metadata = ['guard' => $event->guard];

        if (is_string($email) && $email !== '') {
            $metadata['email_hash'] = hash_hmac('sha256', strtolower($email), (string) config('app.key'));
            $metadata['email_masked'] = self::mask($email);
        }

        $this->auditLogger->record(AuditAction::AuthFailed, null, metadata: $metadata);
    }

    /**
     * Devuelve `j***@d***.tld` para forenses sin PII completa.
     */
    private static function mask(string $email): string
    {
        if (! str_contains($email, '@')) {
            return mb_substr($email, 0, 1).'***';
        }

        [$local, $domain] = explode('@', $email, 2);
        $localMasked = mb_substr($local, 0, 1).'***';

        $domainParts = explode('.', $domain);
        if (count($domainParts) >= 2) {
            $tld = array_pop($domainParts);
            $domainMasked = mb_substr(implode('.', $domainParts), 0, 1).'***'.'.'.$tld;
        } else {
            $domainMasked = mb_substr($domain, 0, 1).'***';
        }

        return $localMasked.'@'.$domainMasked;
    }
}
