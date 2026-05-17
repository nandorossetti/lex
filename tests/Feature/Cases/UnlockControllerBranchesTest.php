<?php

namespace Tests\Feature\Cases;

use App\Enums\ConfidentialityLevel;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\LegalCase;
use App\Models\User;
use App\Services\Cases\CaseAccessGuard;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Ramas no cubiertas de App\Http\Controllers\Cases\UnlockController:
 *  - show() redirige a la show si el caso no requiere contraseña.
 *  - show() redirige a la show si la sesión ya está desbloqueada.
 *  - show() renderiza la pantalla con hasPassword=false (caso protegido sin
 *    hash) y canReset según rol admin.
 *  - unlock() redirige sin validar si el caso no requiere contraseña.
 */
class UnlockControllerBranchesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function admin(): User
    {
        $u = User::factory()->create();
        $u->assignRole(UserRole::Admin->value);

        return $u;
    }

    public function test_show_redirects_when_case_not_protected(): void
    {
        $admin = $this->admin();
        $case = LegalCase::factory()->create([
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
            'responsible_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('cases.unlock.show', $case))
            ->assertRedirect(route('cases.show', $case));
    }

    public function test_show_redirects_when_already_unlocked(): void
    {
        $admin = $this->admin();
        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
            'access_password_hash' => Hash::make('Sup3rS3creto!'),
            'responsible_user_id' => $admin->id,
        ]);

        // Desbloquea primero para entrar en la rama isUnlocked.
        $this->actingAs($admin)->post(route('cases.unlock', $case), [
            'access_password' => 'Sup3rS3creto!',
        ])->assertRedirect();

        $this->actingAs($admin)
            ->get(route('cases.unlock.show', $case))
            ->assertRedirect(route('cases.show', $case));
    }

    public function test_show_renders_unlock_screen_without_password_for_admin(): void
    {
        $admin = $this->admin();
        $client = Client::factory()->create();
        // Protegido pero SIN hash (cambio sin migración): hasPassword=false.
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
            'access_password_hash' => null,
            'responsible_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('cases.unlock.show', $case))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('cases/unlock')
                ->where('hasPassword', false)
                ->where('canReset', true)
                ->where('case.id', $case->id)
            );
    }

    public function test_show_renders_with_can_reset_false_for_non_admin(): void
    {
        // dirección puede ver expedientes especialmente protegidos
        // (cases.viewSensitive) pero NO es admin → canReset=false.
        $direccion = User::factory()->create();
        $direccion->assignRole(UserRole::Direccion->value);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
            'access_password_hash' => Hash::make('Sup3rS3creto!'),
            'responsible_user_id' => $direccion->id,
        ]);

        $this->actingAs($direccion)
            ->get(route('cases.unlock.show', $case))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('hasPassword', true)
                ->where('canReset', false)
            );
    }

    public function test_unlock_post_redirects_when_case_not_protected(): void
    {
        $admin = $this->admin();
        $case = LegalCase::factory()->create([
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
            'responsible_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->post(route('cases.unlock', $case), ['access_password' => 'whatever'])
            ->assertRedirect(route('cases.show', $case))
            ->assertSessionHasNoErrors();
    }

    public function test_unlock_show_requires_view_authorization(): void
    {
        // Un abogado NO responsable no puede ver el caso → 403 también aquí.
        $owner = User::factory()->create();
        $owner->assignRole(UserRole::Abogado->value);
        $intruder = User::factory()->create();
        $intruder->assignRole(UserRole::Abogado->value);

        $case = LegalCase::factory()->create([
            'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
            'access_password_hash' => Hash::make('Sup3rS3creto!'),
            'responsible_user_id' => $owner->id,
        ]);

        $this->actingAs($intruder)
            ->get(route('cases.unlock.show', $case))
            ->assertForbidden();
    }

    public function test_ttl_constant_is_positive(): void
    {
        self::assertGreaterThan(0, CaseAccessGuard::TTL_SECONDS);
    }
}
