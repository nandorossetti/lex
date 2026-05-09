<?php

namespace App\Listeners;

use App\Enums\AuditAction;
use App\Services\Security\AuditLogger;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;

class RecordLogoutAudit
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function handle(Logout $event): void
    {
        $entity = $event->user instanceof Model ? $event->user : null;
        $this->auditLogger->record(
            AuditAction::AuthLogout,
            $entity,
            metadata: [
                'guard' => $event->guard,
            ],
        );
    }
}
