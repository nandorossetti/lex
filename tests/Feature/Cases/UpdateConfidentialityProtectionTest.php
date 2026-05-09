<?php

namespace Tests\Feature\Cases;

use App\Enums\ConfidentialityLevel;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Code-review B-1 / Security I-2 Fase 3: el endpoint update no debe permitir
 * cambiar `confidentiality_level` sin `cases.viewSensitive`. Cierra bypass
 * detectado en Ola 3B.
 */
class UpdateConfidentialityProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_abogado_responsible_cannot_change_confidentiality_level_without_permission(): void
    {
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $abogado->id,
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
        ]);

        $this->actingAs($abogado)
            ->put(route('cases.update', $case), [
                'title' => $case->title,
                'opened_at' => $case->opened_at->toDateString(),
                'legal_area' => $case->legal_area->value,
                'confidentiality_level' => ConfidentialityLevel::MuyConfidencial->value,
            ])
            ->assertSessionHasErrors('confidentiality_level');

        $case->refresh();
        self::assertSame(
            ConfidentialityLevel::Normal->value,
            $case->confidentiality_level->value,
            'Confidentiality level must NOT change without permission',
        );
    }

    public function test_admin_can_change_confidentiality_level(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
        ]);

        $this->actingAs($admin)
            ->put(route('cases.update', $case), [
                'title' => $case->title,
                'opened_at' => $case->opened_at->toDateString(),
                'legal_area' => $case->legal_area->value,
                'confidentiality_level' => ConfidentialityLevel::MuyConfidencial->value,
            ])
            ->assertSessionDoesntHaveErrors();

        $case->refresh();
        self::assertSame(
            ConfidentialityLevel::MuyConfidencial->value,
            $case->confidentiality_level->value,
        );
    }

    public function test_unchanged_confidentiality_level_does_not_trigger_validation(): void
    {
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $abogado->id,
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
        ]);

        $this->actingAs($abogado)
            ->put(route('cases.update', $case), [
                'title' => 'Título nuevo',
                'opened_at' => $case->opened_at->toDateString(),
                'legal_area' => $case->legal_area->value,
                'confidentiality_level' => ConfidentialityLevel::Normal->value,
            ])
            ->assertSessionDoesntHaveErrors();

        $case->refresh();
        self::assertSame('Título nuevo', $case->title);
    }
}
