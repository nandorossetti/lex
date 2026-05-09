<?php

namespace Tests\Feature\Cases;

use App\Enums\AuditAction;
use App\Enums\ConfidentialityLevel;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * I-1 del audit Fase 3: la apertura de la pantalla `edit` y la entrada al
 * `update` también deben auditarse cuando confidencialidad ≥ muy_confidencial.
 * Sin esto, un admin puede editar un caso reservado sin dejar rastro.
 */
class SensitiveCaseEditAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function adminAndSensitiveCase(): array
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
            'confidentiality_level' => ConfidentialityLevel::MuyConfidencial->value,
        ]);

        return [$admin, $case];
    }

    public function test_opening_edit_of_sensitive_case_records_viewed_sensitive_audit(): void
    {
        [$admin, $case] = $this->adminAndSensitiveCase();
        AuditLog::query()->delete();

        $this->actingAs($admin)
            ->get(route('cases.edit', $case))
            ->assertOk();

        $log = AuditLog::query()
            ->where('action', AuditAction::CaseViewedSensitive->value)
            ->where('entity_id', $case->id)
            ->latest('id')->first();

        self::assertNotNull($log, 'edit on sensitive case must be audited');
        self::assertSame(
            ConfidentialityLevel::MuyConfidencial->value,
            $log->metadata['confidentiality_level'] ?? null,
        );
        self::assertSame('edit', $log->metadata['context'] ?? null);
    }

    public function test_opening_edit_of_normal_case_does_not_record_viewed_sensitive_audit(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
        ]);

        AuditLog::query()->delete();

        $this->actingAs($admin)
            ->get(route('cases.edit', $case))
            ->assertOk();

        $count = AuditLog::query()
            ->where('action', AuditAction::CaseViewedSensitive->value)
            ->count();

        self::assertSame(0, $count, 'Edit on normal case must NOT trigger viewed_sensitive');
    }
}
