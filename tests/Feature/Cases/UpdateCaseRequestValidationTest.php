<?php

namespace Tests\Feature\Cases;

use App\Enums\ConfidentialityLevel;
use App\Enums\UserRole;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Reglas de App\Http\Requests\Cases\UpdateCaseRequest, en particular las dos
 * comprobaciones de withValidator():
 *  1. Cambiar confidentiality_level exige permiso cases.viewSensitive.
 *  2. Promover a especialmente_protegido sin hash previo exige access_password.
 */
class UpdateCaseRequestValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_changing_confidentiality_without_viewsensitive_is_rejected(): void
    {
        // administrativo: tiene cases.update pero no cases.viewSensitive.
        $user = User::factory()->create();
        $user->assignRole(UserRole::Administrativo->value);

        $case = LegalCase::factory()->create([
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
            'responsible_user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->from(route('cases.show', $case))
            ->put(route('cases.update', $case), [
                'title' => $case->title,
                'legal_area' => 'civil',
                'opened_at' => $case->opened_at->toDateString(),
                'confidentiality_level' => ConfidentialityLevel::Confidencial->value,
            ])
            ->assertSessionHasErrors('confidentiality_level');
    }

    public function test_same_confidentiality_value_is_a_noop_and_passes(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Administrativo->value);

        $case = LegalCase::factory()->create([
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
            'responsible_user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->put(route('cases.update', $case), [
                'title' => 'Cambio sin tocar confidencialidad',
                'legal_area' => 'civil',
                'opened_at' => $case->opened_at->toDateString(),
                'confidentiality_level' => ConfidentialityLevel::Normal->value,
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_promoting_to_especialmente_protegido_without_password_is_rejected(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        $case = LegalCase::factory()->create([
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
            'access_password_hash' => null,
            'responsible_user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->from(route('cases.show', $case))
            ->put(route('cases.update', $case), [
                'title' => $case->title,
                'legal_area' => 'civil',
                'opened_at' => $case->opened_at->toDateString(),
                'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
            ])
            ->assertSessionHasErrors('access_password');
    }

    public function test_promoting_with_existing_hash_does_not_require_new_password(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        $case = LegalCase::factory()->create([
            'confidentiality_level' => ConfidentialityLevel::Confidencial->value,
            'access_password_hash' => Hash::make('YaTeniaClave1!'),
            'responsible_user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->put(route('cases.update', $case), [
                'title' => $case->title,
                'legal_area' => 'civil',
                'opened_at' => $case->opened_at->toDateString(),
                'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_password_must_meet_min_length_and_be_confirmed(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        $case = LegalCase::factory()->create([
            'confidentiality_level' => ConfidentialityLevel::EspecialmenteProtegido->value,
            'access_password_hash' => Hash::make('AlgoValido1!'),
            'responsible_user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->from(route('cases.show', $case))
            ->put(route('cases.update', $case), [
                'title' => $case->title,
                'legal_area' => 'civil',
                'opened_at' => $case->opened_at->toDateString(),
                'access_password' => 'short',
                'access_password_confirmation' => 'mismatch',
            ])
            ->assertSessionHasErrors('access_password');
    }

    public function test_authorization_denied_for_user_without_update(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::SoloLectura->value);

        $case = LegalCase::factory()->create();

        $this->actingAs($user)
            ->put(route('cases.update', $case), [
                'title' => 'No autorizado',
                'legal_area' => 'civil',
                'opened_at' => $case->opened_at->toDateString(),
            ])
            ->assertForbidden();
    }
}
