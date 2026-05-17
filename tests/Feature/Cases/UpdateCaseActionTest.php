<?php

namespace Tests\Feature\Cases;

use App\Actions\Cases\UpdateCase;
use App\Enums\AuditAction;
use App\Enums\CaseStatus;
use App\Enums\ConfidentialityLevel;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cobertura directa de App\Actions\Cases\UpdateCase: actualización de campos,
 * protección de number/client_id, cambio de estado (delegación en
 * ChangeCaseStatus + auditoría), y set de access_password con auditoría
 * `case.access_password_set` solo cuando el caso es especialmente protegido.
 */
class UpdateCaseActionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_updates_fields_and_sets_updated_by(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        $case = LegalCase::factory()->create(['title' => 'Original']);

        $result = app(UpdateCase::class)($case, [
            'title' => 'Modificado',
            'subject' => 'Nuevo asunto',
        ], $user);

        self::assertSame('Modificado', $result->title);
        self::assertSame('Nuevo asunto', $result->subject);
        self::assertSame($user->id, (int) $result->updated_by);
    }

    public function test_ignores_protected_number_and_client_id(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        $case = LegalCase::factory()->create();
        $originalNumber = $case->number;
        $originalClient = $case->client_id;

        $result = app(UpdateCase::class)($case, [
            'number' => 'HACK-9999',
            'client_id' => 999999,
            'title' => 'X',
        ], $user);

        self::assertSame($originalNumber, $result->number);
        self::assertSame($originalClient, $result->client_id);
    }

    public function test_status_change_delegates_and_audits(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        $case = LegalCase::factory()->create(['status' => CaseStatus::Abierto->value]);

        $result = app(UpdateCase::class)($case, [
            'status' => CaseStatus::EnTramite->value,
        ], $user);

        self::assertSame(CaseStatus::EnTramite, $result->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::CaseStatusChanged->value,
            'entity_type' => LegalCase::class,
            'entity_id' => (string) $case->id,
        ]);
    }

    public function test_same_status_does_not_emit_status_changed_audit(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        $case = LegalCase::factory()->create(['status' => CaseStatus::Abierto->value]);

        app(UpdateCase::class)($case, [
            'status' => CaseStatus::Abierto->value,
            'title' => 'sin cambio de estado',
        ], $user);

        self::assertSame(
            0,
            AuditLog::query()
                ->where('action', AuditAction::CaseStatusChanged->value)
                ->where('entity_id', (string) $case->id)
                ->count()
        );
    }

    public function test_access_password_set_when_case_is_especialmente_protegido(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        $case = LegalCase::factory()->create([
            'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
        ]);

        $result = app(UpdateCase::class)($case, [
            'access_password' => 'NuevaClave!23',
            'access_password_confirmation' => 'NuevaClave!23',
        ], $user);

        self::assertNotNull($result->access_password_hash);
        self::assertTrue(Hash::check('NuevaClave!23', (string) $result->access_password_hash));

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::CaseAccessPasswordSet->value,
            'entity_type' => LegalCase::class,
            'entity_id' => (string) $case->id,
        ]);
    }

    public function test_access_password_ignored_when_not_protected(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        $case = LegalCase::factory()->create([
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
        ]);

        $result = app(UpdateCase::class)($case, [
            'access_password' => 'Irrelevante!23',
            'access_password_confirmation' => 'Irrelevante!23',
        ], $user);

        self::assertNull($result->access_password_hash);

        self::assertSame(
            0,
            AuditLog::query()
                ->where('action', AuditAction::CaseAccessPasswordSet->value)
                ->where('entity_id', (string) $case->id)
                ->count()
        );
    }

    public function test_works_without_user_argument(): void
    {
        $case = LegalCase::factory()->create();

        $result = app(UpdateCase::class)($case, ['title' => 'Sin usuario']);

        self::assertSame('Sin usuario', $result->title);
        self::assertNull($result->updated_by);
    }
}
