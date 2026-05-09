<?php

namespace Tests\Feature\Auditing;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginEventAuditedTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_login_records_auth_login_audit(): void
    {
        $user = User::factory()->create([
            'email' => 'mar@lex.local',
            'password' => 'PassSegura1!',
        ]);

        AuditLog::query()->delete();

        $this->post(route('login.store'), [
            'email' => 'mar@lex.local',
            'password' => 'PassSegura1!',
        ]);

        $this->assertAuthenticatedAs($user);

        $log = AuditLog::query()
            ->where('action', AuditAction::AuthLogin->value)
            ->latest('id')->first();

        self::assertNotNull($log, 'auth.login audit log not recorded');
        self::assertSame($user->id, $log->user_id);
    }

    public function test_failed_login_records_auth_failed_audit_without_storing_plain_email(): void
    {
        User::factory()->create([
            'email' => 'mar@lex.local',
            'password' => 'PassSegura1!',
        ]);

        AuditLog::query()->delete();

        $this->post(route('login.store'), [
            'email' => 'mar@lex.local',
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();

        $log = AuditLog::query()
            ->where('action', AuditAction::AuthFailed->value)
            ->latest('id')->first();

        self::assertNotNull($log, 'auth.failed audit log not recorded');
        self::assertNull($log->user_id, 'failed login should not bind to user');

        // No PII in the clear; hash + masked form for forensics only.
        self::assertArrayNotHasKey('email', $log->metadata ?? []);
        self::assertSame('m***@l***.local', $log->metadata['email_masked'] ?? null);

        $expectedHash = hash_hmac('sha256', 'mar@lex.local', (string) config('app.key'));
        self::assertSame($expectedHash, $log->metadata['email_hash'] ?? null);
    }

    public function test_logout_records_auth_logout_audit(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        AuditLog::query()->delete();

        $this->post(route('logout'));

        $log = AuditLog::query()
            ->where('action', AuditAction::AuthLogout->value)
            ->latest('id')->first();

        self::assertNotNull($log, 'auth.logout audit log not recorded');
        self::assertSame($user->id, $log->user_id);
    }
}
