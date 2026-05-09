<?php

namespace Tests\Feature\Search;

use App\Enums\ConfidentialityLevel;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Confidencialidad en el buscador (CLAUDE.md sec. 13 + sec. 10).
 *
 * Un caso muy_confidencial / especialmente_protegido NO debe aparecer en los
 * resultados de un usuario sin `cases.viewSensitive`, aunque coincida con el
 * término. La filtración debe ocurrir en backend; el frontend no se debe
 * usar para ocultar resultados sensibles.
 */
class SearchSensitiveCaseHiddenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_abogado_does_not_see_muy_confidencial_case_in_results(): void
    {
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);

        $client = Client::factory()->create();

        // Caso normal del abogado.
        $normal = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $abogado->id,
            'title' => 'Reclamación divorcio confidencial keyword',
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
        ]);

        // Caso muy_confidencial del MISMO abogado: NO debe aparecer porque
        // no tiene cases.viewSensitive.
        $sensitive = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $abogado->id,
            'title' => 'Asunto reservado confidencial keyword',
            'confidentiality_level' => ConfidentialityLevel::MuyConfidencial->value,
        ]);

        $this->actingAs($abogado)
            ->get(route('search.index', ['q' => 'confidencial']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('search/index')
                ->where('results.cases.0.id', $normal->id)
                ->where('results.total', 1)
            );
    }

    public function test_admin_sees_muy_confidencial_case(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $client = Client::factory()->create();

        $sensitive = LegalCase::factory()->create([
            'client_id' => $client->id,
            'title' => 'Asunto reservado palabra_unica',
            'confidentiality_level' => ConfidentialityLevel::MuyConfidencial->value,
        ]);

        $this->actingAs($admin)
            ->get(route('search.index', ['q' => 'palabra_unica']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('search/index')
                ->where('results.cases.0.id', $sensitive->id)
            );
    }

    public function test_abogado_does_not_see_other_users_cases(): void
    {
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);

        $other = User::factory()->create();
        $other->assignRole(UserRole::Abogado->value);

        $client = Client::factory()->create();

        // Caso de otro abogado (no responsable del actor).
        $foreign = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $other->id,
            'title' => 'Asunto único otro_abogado',
            'confidentiality_level' => ConfidentialityLevel::Normal->value,
        ]);

        $this->actingAs($abogado)
            ->get(route('search.index', ['q' => 'otro_abogado']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('search/index')
                ->where('results.total', 0)
            );
    }
}
