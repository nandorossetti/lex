<?php

namespace Tests\Feature\Cases;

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
 * Regresión post-demo: el ShowController debe pasar `options.{legal_areas,
 * statuses, priorities, confidentiality_levels, party_roles, jurisdictions,
 * proceeding_phases}` para que cases/show.tsx pueda traducir enums a labels.
 */
class ShowControllerOptionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_payload_includes_all_required_options_for_the_view(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $client = Client::factory()->create();
        $case = LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('cases.show', $case))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('cases/show')
                ->has('options.legal_areas')
                ->has('options.statuses')
                ->has('options.priorities')
                ->has('options.confidentiality_levels')
                ->has('options.party_roles')
                ->has('options.jurisdictions')
                ->has('options.proceeding_phases')
            );
    }
}
