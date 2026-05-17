<?php

namespace Tests\Unit\Models;

use App\Models\AuditLog;
use App\Models\EmailAccount;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cobertura de App\Models\User: scope `active` y relaciones no triviales.
 */
class UserModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_scope_excludes_inactive_and_disabled_users(): void
    {
        $active = User::factory()->create(['is_active' => true, 'disabled_at' => null]);
        User::factory()->create(['is_active' => false, 'disabled_at' => null]);
        User::factory()->create(['is_active' => true, 'disabled_at' => now()]);

        $ids = User::query()->active()->pluck('id')->all();

        self::assertSame([$active->id], $ids);
    }

    public function test_casts_normalize_boolean_and_datetimes(): void
    {
        $user = User::factory()->create([
            'is_active' => 1,
            'last_login_at' => '2026-01-02 03:04:05',
        ]);

        $user = $user->fresh();

        self::assertIsBool($user->is_active);
        self::assertTrue($user->is_active);
        self::assertInstanceOf(CarbonInterface::class, $user->last_login_at);
    }

    public function test_audit_logs_relation(): void
    {
        $user = User::factory()->create();
        AuditLog::query()->create([
            'user_id' => $user->id,
            'action' => 'auth.login',
            'entity_type' => User::class,
            'entity_id' => $user->id,
        ]);

        // El trait Auditable puede registrar `user.created` al crear el usuario,
        // por eso comprobamos presencia y no recuento exacto.
        $actions = $user->auditLogs()->pluck('action')->all();
        self::assertContains('auth.login', $actions);
    }

    public function test_email_accounts_relation(): void
    {
        $user = User::factory()->create();
        EmailAccount::factory()->count(2)->create(['user_id' => $user->id]);
        EmailAccount::factory()->create();

        self::assertCount(2, $user->emailAccounts);
    }
}
