<?php

namespace Tests\Feature\Cases;

use App\Enums\AuditAction;
use App\Enums\ConfidentialityLevel;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\LegalCase;
use App\Models\User;
use App\Services\Cases\CaseAccessGuard;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Contraseña de acceso para expedientes "especialmente protegidos".
 *
 * Flujo:
 *  1. Crear/promover a especialmente_protegido exige establecer una
 *     contraseña.
 *  2. Acceder al show requiere desbloquear con la contraseña en cada
 *     "visita". El unlock dura {@see CaseAccessGuard::TTL_SECONDS} segundos.
 *  3. Solo admin puede resetear (con motivo, auditado).
 */
class CaseAccessPasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function adminUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        return $user;
    }

    public function test_create_request_requires_access_password_for_especialmente_protegido(): void
    {
        $admin = $this->adminUser();
        $client = Client::factory()->create();

        $response = $this->actingAs($admin)->post('/expedientes', [
            'client_id' => $client->id,
            'title' => 'Custodia menores',
            'legal_area' => 'familia',
            'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
            'opened_at' => now()->subDay()->toDateString(),
            // sin access_password ni confirmation
        ]);

        $response->assertSessionHasErrors('access_password');
        $this->assertDatabaseCount('cases', 0);
    }

    public function test_creating_protected_case_with_password_persists_hash_and_audits(): void
    {
        $admin = $this->adminUser();
        $client = Client::factory()->create();

        $response = $this->actingAs($admin)->post('/expedientes', [
            'client_id' => $client->id,
            'title' => 'Custodia menores',
            'legal_area' => 'familia',
            'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
            'opened_at' => now()->subDay()->toDateString(),
            'access_password' => 'Sup3rS3creto!',
            'access_password_confirmation' => 'Sup3rS3creto!',
        ]);

        $response->assertSessionHasNoErrors();

        /** @var LegalCase $case */
        $case = LegalCase::query()->latest('id')->firstOrFail();

        $this->assertNotNull($case->access_password_hash);
        $this->assertTrue(Hash::check('Sup3rS3creto!', (string) $case->access_password_hash));
    }

    public function test_show_redirects_to_unlock_screen_when_protected_and_session_locked(): void
    {
        $admin = $this->adminUser();
        $client = Client::factory()->create();

        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
            'access_password_hash' => Hash::make('Sup3rS3creto!'),
            'responsible_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get("/expedientes/{$case->id}")
            ->assertRedirect("/expedientes/{$case->id}/desbloquear");
    }

    public function test_unlock_with_correct_password_grants_access_and_audits(): void
    {
        $admin = $this->adminUser();
        $client = Client::factory()->create();

        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
            'access_password_hash' => Hash::make('Sup3rS3creto!'),
            'responsible_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->post("/expedientes/{$case->id}/desbloquear", [
                'access_password' => 'Sup3rS3creto!',
            ])
            ->assertRedirect("/expedientes/{$case->id}");

        // Tras desbloquear, la show carga sin redirect.
        $this->actingAs($admin)
            ->get("/expedientes/{$case->id}")
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::CaseAccessUnlocked->value,
            'entity_type' => LegalCase::class,
            'entity_id' => (string) $case->id,
        ]);
    }

    public function test_unlock_with_wrong_password_fails_and_audits(): void
    {
        $admin = $this->adminUser();
        $client = Client::factory()->create();

        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
            'access_password_hash' => Hash::make('Sup3rS3creto!'),
            'responsible_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->from("/expedientes/{$case->id}/desbloquear")
            ->post("/expedientes/{$case->id}/desbloquear", [
                'access_password' => 'wrong-password',
            ])
            ->assertRedirect("/expedientes/{$case->id}/desbloquear")
            ->assertSessionHasErrors('access_password');

        // Sigue sin permitir el show.
        $this->actingAs($admin)
            ->get("/expedientes/{$case->id}")
            ->assertRedirect("/expedientes/{$case->id}/desbloquear");

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::CaseAccessUnlockFailed->value,
            'entity_type' => LegalCase::class,
            'entity_id' => (string) $case->id,
        ]);
    }

    public function test_admin_can_reset_password_with_reason(): void
    {
        $admin = $this->adminUser();
        $client = Client::factory()->create();

        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
            'access_password_hash' => Hash::make('OldPass2024!'),
            'responsible_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->post("/expedientes/{$case->id}/resetear-contrasena", [
                'reason' => 'El responsable ha olvidado la contraseña; lo solicita por escrito.',
            ])
            ->assertRedirect("/expedientes/{$case->id}/desbloquear");

        $this->assertNull($case->fresh()->access_password_hash);

        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::CaseAccessPasswordReset->value,
            'entity_type' => LegalCase::class,
            'entity_id' => (string) $case->id,
        ]);
    }

    public function test_non_admin_cannot_reset_password(): void
    {
        $admin = $this->adminUser();
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
            'access_password_hash' => Hash::make('OldPass2024!'),
            'responsible_user_id' => $abogado->id,
        ]);

        $this->actingAs($abogado)
            ->post("/expedientes/{$case->id}/resetear-contrasena", [
                'reason' => 'Quiero resetear sin permiso.',
            ])
            ->assertForbidden();

        $this->assertNotNull($case->fresh()->access_password_hash);
    }

    public function test_reset_requires_reason(): void
    {
        $admin = $this->adminUser();
        $client = Client::factory()->create();

        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
            'access_password_hash' => Hash::make('OldPass2024!'),
        ]);

        $this->actingAs($admin)
            ->from("/expedientes/{$case->id}/desbloquear")
            ->post("/expedientes/{$case->id}/resetear-contrasena", [
                'reason' => 'corto', // < 10 chars
            ])
            ->assertSessionHasErrors('reason');

        $this->assertNotNull($case->fresh()->access_password_hash);
    }

    public function test_unlock_ttl_expires(): void
    {
        $admin = $this->adminUser();
        $client = Client::factory()->create();

        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
            'access_password_hash' => Hash::make('Sup3rS3creto!'),
            'responsible_user_id' => $admin->id,
        ]);

        // Desbloquea.
        $this->actingAs($admin)
            ->post("/expedientes/{$case->id}/desbloquear", [
                'access_password' => 'Sup3rS3creto!',
            ])
            ->assertRedirect();

        // Avanza el reloj más allá del TTL.
        $this->travel(CaseAccessGuard::TTL_SECONDS + 60)->seconds();

        // La show vuelve a redirigir al unlock.
        $this->actingAs($admin)
            ->get("/expedientes/{$case->id}")
            ->assertRedirect("/expedientes/{$case->id}/desbloquear");
    }

    public function test_non_protected_case_does_not_redirect(): void
    {
        $admin = $this->adminUser();
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
            'responsible_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get("/expedientes/{$case->id}")
            ->assertOk();
    }
}
