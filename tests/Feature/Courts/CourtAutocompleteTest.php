<?php

namespace Tests\Feature\Courts;

use App\Enums\UserRole;
use App\Models\Court;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Autocomplete de juzgados (combobox). Catálogo público:
 *  - CourtPolicy::viewAny → true para cualquier autenticado.
 *  - Requiere autenticación (no accesible a invitados).
 *  - Búsqueda por nombre/ciudad/partido judicial, máx 20.
 *  - Solo campos del catálogo (id, name, jurisdiction, city).
 */
class CourtAutocompleteTest extends TestCase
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

    public function test_guest_is_redirected(): void
    {
        $this->get(route('courts.autocomplete', ['q' => 'Sevilla']))
            ->assertRedirect();
    }

    public function test_authenticated_user_can_search(): void
    {
        $u = $this->userWithRole(UserRole::Abogado->value);
        Court::factory()->create(['name' => 'Juzgado de lo Civil de Sevilla', 'city' => 'Sevilla', 'judicial_district' => 'Sevilla']);
        Court::factory()->create(['name' => 'Juzgado Penal Madrid', 'city' => 'Madrid', 'judicial_district' => 'Madrid']);

        $resp = $this->actingAs($u)
            ->getJson(route('courts.autocomplete', ['q' => 'Sevilla']))
            ->assertOk();

        $data = $resp->json();
        $this->assertNotEmpty($data);
        foreach ($data as $court) {
            $this->assertSame(['id', 'name', 'jurisdiction', 'city'], array_keys($court));
        }
        $names = array_column($data, 'name');
        $this->assertContains('Juzgado de lo Civil de Sevilla', $names);
        $this->assertNotContains('Juzgado Penal Madrid', $names);
    }

    public function test_empty_term_returns_catalog_capped_at_20(): void
    {
        $u = $this->userWithRole(UserRole::ColaboradorExterno->value);
        Court::factory()->count(25)->create();

        $resp = $this->actingAs($u)
            ->getJson(route('courts.autocomplete'))
            ->assertOk();

        $this->assertCount(20, $resp->json());
    }
}
