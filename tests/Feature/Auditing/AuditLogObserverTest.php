<?php

namespace Tests\Feature\Auditing;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogObserverTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_user_records_user_created_audit_with_operational_whitelist_only(): void
    {
        // RGPD: en `created` solo persiste la whitelist operativa
        // (`is_active`). PII como name/email viven en la fila users.
        $user = User::factory()->create([
            'name' => 'Marta García',
            'email' => 'marta@lex.local',
            'is_active' => true,
        ]);

        $log = AuditLog::query()
            ->where('action', AuditAction::UserCreated->value)
            ->where('entity_type', User::class)
            ->where('entity_id', $user->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'user.created audit log not recorded');
        self::assertSame(true, (bool) ($log->new_values['is_active'] ?? null));
        self::assertArrayNotHasKey('name', $log->new_values ?? [], 'PII name must not appear in audit');
        self::assertArrayNotHasKey('email', $log->new_values ?? [], 'PII email must not appear in audit');
        self::assertNull($log->old_values);
    }

    public function test_updating_user_records_diff_excluding_sensitive_fields(): void
    {
        $user = User::factory()->create([
            'name' => 'Juan Pérez',
            'email' => 'juan@lex.local',
        ]);

        $user->update([
            'name' => 'Juan Pérez Sánchez',
            'password' => 'NuevaPassSegura1!',
        ]);

        $log = AuditLog::query()
            ->where('action', AuditAction::UserUpdated->value)
            ->where('entity_id', $user->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'user.updated audit log not recorded');
        self::assertSame('Juan Pérez', $log->old_values['name'] ?? null);
        self::assertSame('Juan Pérez Sánchez', $log->new_values['name'] ?? null);

        self::assertArrayNotHasKey('password', $log->old_values ?? []);
        self::assertArrayNotHasKey('password', $log->new_values ?? []);
        self::assertArrayNotHasKey('two_factor_secret', $log->new_values ?? []);
    }

    public function test_deleting_user_records_user_deleted_with_old_values(): void
    {
        $user = User::factory()->create([
            'name' => 'Luis Romero',
            'email' => 'luis@lex.local',
        ]);

        $userId = $user->id;
        $user->delete();

        $log = AuditLog::query()
            ->where('action', AuditAction::UserDeleted->value)
            ->where('entity_id', $userId)
            ->latest('id')->first();

        self::assertNotNull($log, 'user.deleted audit log not recorded');
        self::assertSame('Luis Romero', $log->old_values['name'] ?? null);
        self::assertNull($log->new_values);
    }

    public function test_no_audit_log_when_update_only_changes_sensitive_fields(): void
    {
        $user = User::factory()->create();
        AuditLog::query()->delete();

        $user->update(['password' => 'OtraPassSegura1!']);

        $count = AuditLog::query()
            ->where('action', AuditAction::UserUpdated->value)
            ->where('entity_id', $user->id)
            ->count();

        self::assertSame(0, $count, 'sensitive-only updates should not create audit logs');
    }
}
