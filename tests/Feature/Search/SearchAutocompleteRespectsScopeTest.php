<?php

namespace Tests\Feature\Search;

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
 * Autocomplete del topbar: GET /buscar.json con throttle 60,1.
 *
 * Reglas (CLAUDE.md sec. 13):
 *  - Devuelve JSON ligero, máximo 5 por categoría.
 *  - Nunca expone documento entero del cliente (anti-enumeración).
 *  - Respeta el scope/permisos del usuario.
 */
class SearchAutocompleteRespectsScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_autocomplete_limits_to_five_per_category(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $client = Client::factory()->create();

        // 8 casos que coinciden — el endpoint debe devolver máximo 5.
        for ($i = 1; $i <= 8; $i++) {
            LegalCase::factory()->create([
                'client_id' => $client->id,
                'title' => 'Demanda inquilino '.$i,
            ]);
        }

        $response = $this->actingAs($admin)
            ->getJson(route('search.autocomplete', ['q' => 'inquilino']));

        $response->assertOk();
        $payload = $response->json();

        $this->assertCount(5, $payload['cases']);
    }

    public function test_autocomplete_returns_id_and_display_name_only_for_clients(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $client = Client::factory()->withDocument('dni', '99999990K')->create([
            'name' => 'Pedro',
            'surname' => 'Único Apellido',
        ]);

        $response = $this->actingAs($admin)
            ->getJson(route('search.autocomplete', ['q' => 'Único Apellido']));

        $response->assertOk();
        $payload = $response->json();

        $this->assertCount(1, $payload['clients']);
        $this->assertSame($client->id, $payload['clients'][0]['id']);
        $this->assertSame('Pedro Único Apellido', $payload['clients'][0]['display_name']);
        // Anti-enumeración: el JSON ligero NO devuelve el número entero.
        $this->assertArrayNotHasKey('document_number', $payload['clients'][0]);
    }

    public function test_autocomplete_respects_sensitivity_scope(): void
    {
        $abogado = User::factory()->create();
        $abogado->assignRole(UserRole::Abogado->value);

        $client = Client::factory()->create();

        // Caso muy_confidencial del propio abogado: NO debe aparecer.
        LegalCase::factory()->create([
            'client_id' => $client->id,
            'responsible_user_id' => $abogado->id,
            'title' => 'Reservado xyzasunto',
            'confidentiality_level' => ConfidentialityLevel::MuyConfidencial->value,
        ]);

        $response = $this->actingAs($abogado)
            ->getJson(route('search.autocomplete', ['q' => 'xyzasunto']));

        $response->assertOk();
        $payload = $response->json();

        $this->assertCount(0, $payload['cases']);
    }

    public function test_autocomplete_short_query_returns_empty(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $response = $this->actingAs($admin)
            ->getJson(route('search.autocomplete', ['q' => 'a']));

        $response->assertOk();
        $payload = $response->json();
        $this->assertSame(0, $payload['total']);
    }

    public function test_autocomplete_unauthenticated_blocked(): void
    {
        $this->getJson(route('search.autocomplete', ['q' => 'cualquier']))
            ->assertStatus(401);
    }
}
