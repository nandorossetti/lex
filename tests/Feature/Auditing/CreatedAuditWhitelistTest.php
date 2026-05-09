<?php

namespace Tests\Feature\Auditing;

use App\Enums\AuditAction;
use App\Enums\ClientType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Audit log on `created` debe almacenar SOLO claves operativas (whitelist),
 * no la PII completa de la entidad. La fila ya existe en su tabla; duplicar
 * nombre/apellido/email/document_number en `audit_logs.new_values` es PII
 * redundante y peligrosa para retención. Resuelve bloqueante #4 del audit
 * de seguridad de Fase 2.
 */
class CreatedAuditWhitelistTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_user_created_audit_does_not_persist_pii_fields(): void
    {
        $user = User::factory()->create([
            'name' => 'Marta García',
            'email' => 'marta@lex.local',
        ]);

        $log = AuditLog::query()
            ->where('action', AuditAction::UserCreated->value)
            ->where('entity_id', $user->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'user.created must be recorded');

        $new = $log->new_values ?? [];
        self::assertArrayNotHasKey('name', $new, 'name (PII) must NOT be in created log');
        self::assertArrayNotHasKey('email', $new, 'email (PII) must NOT be in created log');
        self::assertArrayNotHasKey('password', $new);
    }

    public function test_client_created_audit_does_not_persist_pii_fields(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $this->actingAs($admin);

        $client = Client::factory()->create([
            'type' => ClientType::PersonaFisica->value,
            'name' => 'Marta',
            'surname' => 'García',
            'document_number' => '12345678Z',
        ]);

        $log = AuditLog::query()
            ->where('action', AuditAction::ClientCreated->value)
            ->where('entity_id', $client->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'client.created must be recorded');

        $new = $log->new_values ?? [];
        self::assertArrayNotHasKey('name', $new);
        self::assertArrayNotHasKey('surname', $new);
        self::assertArrayNotHasKey('business_name', $new);
        self::assertArrayNotHasKey('document_number', $new);
        self::assertArrayNotHasKey('birth_date', $new);
        self::assertArrayNotHasKey('nationality', $new);
        self::assertArrayNotHasKey('marital_status', $new);
        self::assertArrayNotHasKey('profession', $new);

        // Operational whitelist still arrives for forensics:
        self::assertSame(ClientType::PersonaFisica->value, $new['type'] ?? null);
    }
}
