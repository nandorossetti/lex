<?php

namespace Tests\Feature\Auditing;

use App\Enums\AuditAction;
use App\Jobs\PurgeOldAuditLogsJob;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * F10: política de retención LOPDGDD/secreto profesional. Logs > 6 años se
 * borran físicamente del audit_logs. Los más recientes se preservan
 * indefinidamente para trazabilidad operativa.
 */
class PurgeOldAuditLogsJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_purges_audit_logs_older_than_retention_threshold(): void
    {
        config(['lex.audit.retention_years' => 6]);
        $user = User::factory()->create();

        // Antiguos (>= 7 años) — deben borrarse.
        $old1 = AuditLog::create([
            'user_id' => $user->id,
            'action' => AuditAction::AuthLogin->value,
            'created_at' => now()->subYears(7),
        ]);
        $old2 = AuditLog::create([
            'user_id' => $user->id,
            'action' => AuditAction::UserCreated->value,
            'created_at' => now()->subYears(8),
        ]);

        // Recientes (< 6 años) — deben preservarse.
        $recent = AuditLog::create([
            'user_id' => $user->id,
            'action' => AuditAction::AuthLogin->value,
            'created_at' => now()->subYears(2),
        ]);

        (new PurgeOldAuditLogsJob)->handle();

        self::assertNull(AuditLog::find($old1->id), 'log de 7 años debe purgarse');
        self::assertNull(AuditLog::find($old2->id), 'log de 8 años debe purgarse');
        self::assertNotNull(AuditLog::find($recent->id), 'log reciente debe preservarse');
    }

    public function test_purge_is_idempotent(): void
    {
        config(['lex.audit.retention_years' => 6]);
        $user = User::factory()->create();

        AuditLog::create([
            'user_id' => $user->id,
            'action' => AuditAction::AuthLogin->value,
            'created_at' => now()->subYears(10),
        ]);

        (new PurgeOldAuditLogsJob)->handle();
        (new PurgeOldAuditLogsJob)->handle(); // Segunda invocación sin error.

        self::assertSame(0, AuditLog::query()->where('created_at', '<', now()->subYears(6))->count());
    }

    public function test_retention_years_is_configurable(): void
    {
        config(['lex.audit.retention_years' => 1]);
        $user = User::factory()->create();

        $beyond = AuditLog::create([
            'user_id' => $user->id,
            'action' => AuditAction::AuthLogin->value,
            'created_at' => now()->subYears(2),
        ]);
        $within = AuditLog::create([
            'user_id' => $user->id,
            'action' => AuditAction::AuthLogin->value,
            'created_at' => now()->subMonths(6),
        ]);

        (new PurgeOldAuditLogsJob)->handle();

        self::assertNull(AuditLog::find($beyond->id));
        self::assertNotNull(AuditLog::find($within->id));
    }
}
