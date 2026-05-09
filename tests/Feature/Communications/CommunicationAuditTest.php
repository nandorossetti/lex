<?php

namespace Tests\Feature\Communications;

use App\Enums\AuditAction;
use App\Enums\CommunicationDirection;
use App\Enums\CommunicationType;
use App\Enums\CommunicationVisibility;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Communication;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Auditoría completa: creación, edición y borrado producen audit_logs.
 * `summary` y `next_action` (PII) NO aparecen en los diffs.
 */
class CommunicationAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function setupAdminCase(): array
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $case = LegalCase::factory()->create([
            'client_id' => Client::factory()->create()->id,
            'responsible_user_id' => $admin->id,
        ]);

        return [$admin, $case];
    }

    public function test_creation_audit_logged(): void
    {
        [$admin, $case] = $this->setupAdminCase();
        $this->actingAs($admin);
        AuditLog::query()->delete();

        $this->post(route('communications.store', $case), [
            'type' => CommunicationType::Reunion->value,
            'direction' => CommunicationDirection::Interna->value,
            'occurred_at' => now()->subHour()->toIso8601String(),
            'subject' => 'Reunión cliente',
            'summary' => 'PII: el cliente reveló secretos.',
            'visibility' => CommunicationVisibility::Confidencial->value,
        ])->assertRedirect();

        $log = AuditLog::query()
            ->where('action', AuditAction::CommunicationCreated->value)
            ->latest('id')->first();

        self::assertNotNull($log);
        self::assertSame(CommunicationType::Reunion->value, $log->new_values['type'] ?? null);
        self::assertSame(CommunicationVisibility::Confidencial->value, $log->new_values['visibility'] ?? null);
        self::assertArrayNotHasKey('summary', $log->new_values ?? []);
    }

    public function test_update_audit_logged_and_summary_redacted(): void
    {
        [$admin, $case] = $this->setupAdminCase();
        $this->actingAs($admin);

        $com = Communication::factory()->create([
            'case_id' => $case->id,
            'user_id' => $admin->id,
            'subject' => 'Antes',
            'summary' => 'PII vieja',
        ]);
        AuditLog::query()->delete();

        $this->put(route('communications.update', $com), [
            'subject' => 'Después',
            'summary' => 'PII nueva',
        ])->assertRedirect();

        $log = AuditLog::query()
            ->where('action', AuditAction::CommunicationUpdated->value)
            ->where('entity_id', $com->id)
            ->latest('id')->first();

        self::assertNotNull($log);
        self::assertSame('Antes', $log->old_values['subject'] ?? null);
        self::assertSame('Después', $log->new_values['subject'] ?? null);
        self::assertArrayNotHasKey('summary', $log->old_values ?? []);
        self::assertArrayNotHasKey('summary', $log->new_values ?? []);
    }

    public function test_delete_audit_logged(): void
    {
        [$admin, $case] = $this->setupAdminCase();
        $this->actingAs($admin);

        $com = Communication::factory()->create([
            'case_id' => $case->id,
            'user_id' => $admin->id,
            'type' => CommunicationType::Email->value,
            'summary' => 'PII a borrar',
        ]);
        AuditLog::query()->delete();

        $this->delete(route('communications.destroy', $com))
            ->assertRedirect();

        $log = AuditLog::query()
            ->where('action', AuditAction::CommunicationDeleted->value)
            ->where('entity_id', $com->id)
            ->latest('id')->first();

        self::assertNotNull($log);
        self::assertSame(CommunicationType::Email->value, $log->old_values['type'] ?? null);
        self::assertArrayNotHasKey('summary', $log->old_values ?? []);
    }
}
