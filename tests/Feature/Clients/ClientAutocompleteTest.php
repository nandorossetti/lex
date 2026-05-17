<?php

namespace Tests\Feature\Clients;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Autocomplete de clientes (combobox). Anti-enumeración:
 *  - Requiere `clients.viewAny`.
 *  - Término < 2 chars → [] (no enumera catálogo completo).
 *  - document_number enmascarado a últimos 4.
 *  - Máx 20 resultados.
 */
class ClientAutocompleteTest extends TestCase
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

    public function test_requires_view_any_permission(): void
    {
        $u = $this->userWithRole(UserRole::ColaboradorExterno->value);

        $this->actingAs($u)
            ->getJson(route('clients.autocomplete', ['q' => 'Martina']))
            ->assertForbidden();
    }

    public function test_short_term_returns_empty(): void
    {
        $u = $this->userWithRole(UserRole::Abogado->value);
        Client::factory()->create(['name' => 'Aa', 'surname' => 'Bb']);

        $this->actingAs($u)
            ->getJson(route('clients.autocomplete', ['q' => 'A']))
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_matches_and_redacts_document_number(): void
    {
        $u = $this->userWithRole(UserRole::Abogado->value);
        Client::factory()->create([
            'name' => 'Marina',
            'surname' => 'Quintela Ruiz',
            'document_number' => '12345678Z',
        ]);

        $resp = $this->actingAs($u)
            ->getJson(route('clients.autocomplete', ['q' => 'Marina']))
            ->assertOk();

        $data = $resp->json();
        $this->assertCount(1, $data);
        $this->assertSame('•••••678Z', $data[0]['document_number_redacted']);
        $this->assertArrayNotHasKey('document_number', $data[0]);
    }

    public function test_limits_to_20_results(): void
    {
        $u = $this->userWithRole(UserRole::Abogado->value);
        Client::factory()->count(25)->create(['surname' => 'Comunidad Vecinos Demo']);

        $resp = $this->actingAs($u)
            ->getJson(route('clients.autocomplete', ['q' => 'Comunidad Vecinos']))
            ->assertOk();

        $this->assertCount(20, $resp->json());
    }
}
