<?php

namespace Tests\Feature\Communications;

use App\Enums\CommunicationVisibility;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Communication;
use App\Models\LegalCase;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Visibilidad de comunicaciones (Fase 5).
 *
 *   visibility = interna       → todos los roles internos con `view` del caso
 *   visibility = cliente       → idem (futuro: portal cliente)
 *   visibility = confidencial  → solo admin/dirección o user_id == creator
 *
 * El listado se filtra antes de enviarlo a Inertia: no se devuelven al
 * frontend comunicaciones que el rol no debe ver.
 */
class CommunicationVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function userWithRole(string $role): User
    {
        $u = User::factory()->create();
        $u->assignRole($role);

        return $u;
    }

    private function setupCase(?User $responsible = null): LegalCase
    {
        return LegalCase::factory()->create([
            'client_id' => Client::factory()->create()->id,
            'responsible_user_id' => $responsible?->id,
        ]);
    }

    public function test_internal_communication_visible_to_responsible_lawyer(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->setupCase($abogado);

        $admin = $this->userWithRole(UserRole::Admin->value);
        $com = Communication::factory()->internal()->create([
            'case_id' => $case->id,
            'user_id' => $admin->id,
        ]);

        $response = $this->actingAs($abogado)->get(route('cases.show', $case));
        $response->assertOk();

        $response->assertInertia(fn (Assert $page) => $page
            ->component('cases/show')
            ->has('communications', 1)
            ->where('communications.0.id', $com->id)
        );
    }

    public function test_client_visibility_communication_visible_to_responsible_lawyer(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->setupCase($abogado);

        $com = Communication::factory()->clientFacing()->create([
            'case_id' => $case->id,
            'user_id' => $this->userWithRole(UserRole::Admin->value)->id,
        ]);

        $this->actingAs($abogado)
            ->get(route('cases.show', $case))
            ->assertInertia(fn (Assert $page) => $page
                ->has('communications', 1)
                ->where('communications.0.id', $com->id)
            );
    }

    public function test_confidential_communication_hidden_from_non_creator_lawyer(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->setupCase($abogado);

        // Confidencial creada por admin, NO por el abogado responsable.
        Communication::factory()->confidential()->create([
            'case_id' => $case->id,
            'user_id' => $admin->id,
            'visibility' => CommunicationVisibility::Confidencial->value,
        ]);

        $this->actingAs($abogado)
            ->get(route('cases.show', $case))
            ->assertInertia(fn (Assert $page) => $page->has('communications', 0));
    }

    public function test_confidential_communication_visible_to_admin(): void
    {
        $admin = $this->userWithRole(UserRole::Admin->value);
        $other = $this->userWithRole(UserRole::Direccion->value);
        $case = $this->setupCase();

        $com = Communication::factory()->confidential()->create([
            'case_id' => $case->id,
            'user_id' => $other->id,
        ]);

        $this->actingAs($admin)
            ->get(route('cases.show', $case))
            ->assertInertia(fn (Assert $page) => $page
                ->has('communications', 1)
                ->where('communications.0.id', $com->id)
            );
    }

    public function test_confidential_communication_visible_to_creator(): void
    {
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->setupCase($abogado);

        $com = Communication::factory()->confidential()->create([
            'case_id' => $case->id,
            'user_id' => $abogado->id, // el propio creador
        ]);

        $this->actingAs($abogado)
            ->get(route('cases.show', $case))
            ->assertInertia(fn (Assert $page) => $page
                ->has('communications', 1)
                ->where('communications.0.id', $com->id)
            );
    }

    public function test_confidential_communication_visible_to_direccion(): void
    {
        $direccion = $this->userWithRole(UserRole::Direccion->value);
        $abogado = $this->userWithRole(UserRole::Abogado->value);
        $case = $this->setupCase($abogado);

        $com = Communication::factory()->confidential()->create([
            'case_id' => $case->id,
            'user_id' => $abogado->id,
        ]);

        $this->actingAs($direccion)
            ->get(route('cases.show', $case))
            ->assertInertia(fn (Assert $page) => $page
                ->has('communications', 1)
                ->where('communications.0.id', $com->id)
            );
    }
}
