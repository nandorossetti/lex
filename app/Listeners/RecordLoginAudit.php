<?php

namespace App\Listeners;

use App\Enums\AuditAction;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;

class RecordLoginAudit
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function handle(Login $event): void
    {
        $entity = $event->user instanceof Model ? $event->user : null;

        if ($event->user instanceof User) {
            $event->user->forceFill([
                'last_login_at' => now(),
                'last_login_ip' => request()?->ip(),
            ])->saveQuietly();
        }

        $this->auditLogger->record(
            AuditAction::AuthLogin,
            $entity,
            metadata: [
                'guard' => $event->guard,
                'remember' => $event->remember,
            ],
        );
    }
}
